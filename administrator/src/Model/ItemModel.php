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
use Alfa\Component\Alfa\Administrator\Event\Items\ItemAfterSaveEvent;
use Alfa\Component\Alfa\Administrator\Event\Items\ItemPrepareFormEvent;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\FieldParams;
use Alfa\Component\Alfa\Administrator\Helper\ItemFieldsAdminHelper;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualAliasConfig;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Model\Traits\HasFeaturedTrait;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartQuantityPolicy;
use Alfa\Component\Alfa\Administrator\Service\Cart\CartRepository;
use Alfa\Component\Alfa\Administrator\Service\Catalog\CommerceChange;
use Alfa\Component\Alfa\Administrator\Service\Catalog\DeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemLabels;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemMethods;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemOptionService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSaveBusyException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemSections;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteResult;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ItemWriteService;
use Alfa\Component\Alfa\Administrator\Service\Catalog\LabelLook;
use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PageSectionRecords;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PriceRowPlaces;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PricesState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PricesStateChanged;
use Alfa\Component\Alfa\Administrator\Service\Catalog\PublishPeriod;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedItems;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RelatedLinksRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\RuleScopeGuard;
use Alfa\Component\Alfa\Administrator\Service\Catalog\ScopeDeleteRefusedException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuIndex;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuInUseException;
use Alfa\Component\Alfa\Administrator\Service\Catalog\SkuUnit;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockState;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockStateChanged;
use Alfa\Component\Alfa\Administrator\Service\Catalog\StockVisibilityPolicy;
use Alfa\Component\Alfa\Administrator\Service\Catalog\VisibilityNotifier;
use Alfa\Component\Alfa\Administrator\Service\Download\Entitlements;
use Alfa\Component\Alfa\Administrator\Service\Download\Storage;
use Alfa\Component\Alfa\Administrator\Service\Inventory\BackorderPolicy;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryCommands;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryContext;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryIntegrityNotice;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryProjectionMismatchException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryReservedFloorException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryTrackingException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryUnitException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryUnitRetirementException;
use Alfa\Component\Alfa\Administrator\Service\Inventory\QuantityDecimal;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceFloor;
use Alfa\Component\Alfa\Administrator\Service\Projection\IndexRebuildLock;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchScope;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Administrator\Service\Setup\ComponentOptions;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Service\Catalog\Labels;
use Alfa\Component\Alfa\Site\Service\Catalog\NewProducts;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use Alfa\Component\Alfa\Site\Service\Pricing\StoredDecimal;
use Closure;
use InvalidArgumentException;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Table\Table;
use Joomla\Database\ParameterType;
use RuntimeException;
use SimpleXMLElement;
use stdClass;
use Throwable;

/**
 * Item model.
 *
 * Price index sync hooks
 * The price index (#__alfa_items_price_index) must be kept in sync whenever
 * an item's published state or pricing data changes. Three hooks are added:
 *
 *   save()          - re-indexes this item after ALL associated data is committed
 *                     (prices, categories, manufacturers, users, usergroups).
 *                     Call order inside save() is critical: syncItem() is LAST.
 *
 *   publish()       - if state becomes 1 (published): re-index the item so it
 *                     appears in the filter with correct prices.
 *                     If state is anything else (0=unpublish, -2=trash): remove
 *                     the item's index rows so it disappears from the filter.
 *
 *   delete()        - remove the item's index rows.
 *                     Note: the FK ON DELETE CASCADE on the index table already
 *                     handles hard deletes automatically. This call is an explicit
 *                     safety net for soft-delete / trash scenarios.
 *
 * All sync operations are wrapped in try/catch and are NON-FATAL: a sync
 * failure is logged as a warning but never blocks the admin save operation.
 *
 * @since  1.0.0
 */
class ItemModel extends AlfaAdminModel
{
    use HasFeaturedTrait;

    /**
     * The records carry an edit lock: their form takes it and the list's Check-in releases it.
     *
     * @var bool
     * @since  3.0.0
     */
    protected $checks_out = true;

    /**
     * What the last save of this model came to.
     *
     * @since  3.0.0
     */
    private ?ItemWriteResult $written = null;

    /**
     * The steps of the product's graph a REST write sends with it, laid on the write the save builds.
     *
     * @var (Closure(ItemWriteService): void)|null
     * @since  3.0.0
     */
    private ?Closure $graph = null;

    /**
     * @var string Alias to manage history control
     */
    public $typeAlias = 'com_alfa.item';

    protected $formName = 'item';

    /**
     * The admin-contract entity of this screen.
     *
     * ORDERING FACTS a contract handler must know:
     * - onAlfaAdminBeforeSave fires AFTER this model's own pre-parent steps, which strip
     *   stock, available_quantity, inventory_stock, backorder and min_qty out of $data:
     *   a handler neither sees nor overrides those; they belong to the inventory domain.
     *   The projection columns, and the tracking setting of an existing item, are also
     *   held out of every row write by ItemTable::store, so no handler or listener can
     *   write them. A save that changes the tracking setting leaves manage_stock out of
     *   $data too: the inventory service writes the change after the row save, together
     *   with the opening stock of a switch to tracked. A save that moves the product into
     *   or out of the archive leaves state out of $data (a new product is written
     *   unpublished): publish() makes the move once the save is done.
     * - onAlfaAdminAfterSave fires once the whole save has committed (the row, multilingual,
     *   media, prices, associations, item-fields, combinations, stock and the archive move are
     *   one transaction), never after a rollback, with the record read as committed; inside a
     *   caller's transaction, at the caller's commit. onItemAfterSave, the domain event, is
     *   heard at the same commit.
     * - save() re-invokes getForm() to merge multilingual data, so the form/prepare-data
     *   pair dispatches a second time during a save request; handlers must be idempotent.
     *
     *
     * @since  2.0.0
     */
    protected string $alfaEntity = 'item';

    /**
     * The states its list's Change status sets: Publish, Unpublish, Archive and Trash.
     *
     * @var list<int>
     * @since  3.0.0
     */
    protected array $listStates = [1, 0, 2, -2];

    /**
     * How many times publish() judges a selection that crosses the archive when
     * another request keeps moving one of its products into or out of the archive
     * meanwhile.
     *
     * @var int
     *
     * @since  2.0.0
     */
    private const ARCHIVE_ATTEMPTS = 3;

    /**
     * The product's quantity rules, stored as exact decimals: the smallest
     * quantity sold, the step it is sold in, and the largest quantity one cart
     * line may hold.
     *
     * @var string[]
     *
     * @since  2.0.0
     */
    private const QUANTITY_RULES = ['quantity_min', 'quantity_step', 'quantity_max'];

    /**
     * @var array<int, object|false> The records getItem() read, by id.
     *
     * @since  1.0.0
     */
    protected $item = [];

    /**
     * Products are moved between categories by the category batch command, so the core copy/move branch is off. No
     * command name turns it off: AdminModel::batch() copies or moves only under a name.
     *
     * @var string
     *
     * @since  1.0.0
     */
    protected $batch_copymove = '';

    protected $batch_commands = [
        'category_id' => 'batchCategory',
        'manufacturer_id' => 'batchManufacturer',
        'label_add' => 'batchLabelAdd',
        'label_remove' => 'batchLabelRemove',
        'user_id' => 'batchUser',
        'usergroup_id' => 'batchUserGroup',
    ];

    /**
     * Where the batch puts the labels it adds: a corner and places of the card and of the product page, NULL each for
     * the label's own (ItemLabels::choice()); read from the batch's label_place before its commands run.
     *
     * @var array{corner: string|null, list_slot: string|null, item_slot: string|null}
     * @since  3.0.0
     */
    private array $batchLabelPlace = ['corner' => null, 'list_slot' => null, 'item_slot' => null];

    /**
     * The main category the batch gives (category_main), 0 for each product's own; read from the batch before its
     * commands run.
     *
     * @since  3.0.0
     */
    private int $batchMain = 0;

    /**
     * What the batch does with each of the products' lists it is given, by the list's field (category_id,
     * manufacturer_id); read from the batch before its commands run (batchListAction()).
     *
     * @var array<string, string>
     * @since  3.0.0
     */
    private array $batchActions = ['category_id' => self::BATCH_ADD, 'manufacturer_id' => self::BATCH_ADD];

    /**
     * The batch's actions on a product's list: give the records, take them away, or make them the list in place of the
     * ones it has (an archived or trashed record a product has stays with it, as the product form keeps it).
     *
     * @since  3.0.0
     */
    public const BATCH_ADD = 'add';

    /** @since  3.0.0 */
    public const BATCH_REMOVE = 'remove';

    /** @since  3.0.0 */
    public const BATCH_REPLACE = 'replace';

    /**
     * The products' lists a batch adds to, removes from or replaces, by the batch field of their records: the field that
     * says what to do with them, the junction table that holds a product's list, its record column and the records'
     * table.
     *
     * @var array<string, array{action: string, junction: string, column: string, table: string}>
     * @since  3.0.0
     */
    public const BATCH_LISTS = [
        'category_id' => ['action' => 'category_action', 'junction' => '#__alfa_items_categories', 'column' => 'category_id', 'table' => '#__alfa_categories'],
        'manufacturer_id' => ['action' => 'manufacturer_action', 'junction' => '#__alfa_items_manufacturers', 'column' => 'manufacturer_id', 'table' => '#__alfa_manufacturers'],
    ];

    /**
     * The batch fields whose new choices the one rule of the record pickers judges (RecordPickerPolicy), besides the
     * categories: the junction table that holds a product's choices, its record column, the dialog's label and the
     * primary column of the records' language tables.
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string}>
     * @since  3.0.0
     */
    private const BATCH_NEW_CHOICES = [
        'manufacturer_id' => ['#__alfa_items_manufacturers', 'manufacturer_id', 'COM_ALFA_BATCH_MANUFACTURER_LABEL', 'id_manufacturer'],
        'label_add' => [ItemLabels::TABLE, 'label_id', 'COM_ALFA_BATCH_LABEL_ADD_LABEL', 'id_label'],
    ];

    /**
     * The tables of the batch fields that are lists of ids.
     *
     * @since  3.0.0
     */
    private const BATCH_ID_TABLES = [
        'category_id' => '#__alfa_categories',
        'manufacturer_id' => '#__alfa_manufacturers',
        'label_add' => '#__alfa_labels',
        'label_remove' => '#__alfa_labels',
        'user_id' => '#__users',
        'usergroup_id' => '#__usergroups',
    ];

    /**
     * The Products list's Batch dialog: its commands; category_action and manufacturer_action, what the batch does with
     * the categories and the manufacturers; category_main, the main category it gives; and label_place, the corner and
     * the places of the card and of the product page of the labels label_add gives.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    public function batchFields(): array
    {
        return [...parent::batchFields(), 'category_action', 'manufacturer_action', 'category_main', 'label_place'];
    }

    /**
     * The Products list's Batch values, judged before anything is written: each list of ids names rows of its table; a
     * category, a manufacturer or a label newly given must be one its picker offers (RecordPickerPolicy), one a product
     * already holds is kept; category_action and manufacturer_action, add, remove or replace, said whenever the list
     * (or, for the categories, a main category) is sent; category_main, a category or empty for each
     * product's own, and a batch that would take a product's main category away without giving a new one is refused
     * (batchCategoryPlan()); label_place, an object of corner, list_slot and item_slot, each a corner or a place the
     * dialog offers or empty for the label's own, and naming one only beside label_add.
     *
     * @param array $commands The dialog's fields, as posted.
     * @param list<int> $pks The products.
     *
     * @return array{0: array, 1: list<Refusal>}
     *
     * @since  3.0.0
     */
    protected function judgeBatch(array $commands, array $pks): array
    {
        $refusals = [];

        // What to do with a list is said whenever the list is sent (the categories' too with a main category): a batch
        // never takes one meaning for another (the dialog always sends it, Add as it starts).
        foreach (self::BATCH_LISTS as $listField => $list) {
            $sent = (\array_key_exists($listField, $commands) && $commands[$listField] !== [''])
                || ($listField === 'category_id' && !\in_array($commands['category_main'] ?? null, [null, '', 0, '0'], true));
            [$this->batchActions[$listField], $actionRefusals] = self::batchListAction(field: $list['action'], value: $commands[$list['action']] ?? null, required: $sent);
            array_push($refusals, ...$actionRefusals);
        }

        foreach (self::BATCH_ID_TABLES as $field => $table) {
            if (!\array_key_exists($field, $commands)) {
                continue;
            }

            [$commands[$field], $listRefusals] = $this->batchIdList(value: $commands[$field], field: $field, table: $table);
            array_push($refusals, ...$listRefusals);

            // A category newly given must be available, a category held is kept: judged for every product. Records
            // taken away are any the products have.
            $removing = ($this->batchActions[$field] ?? self::BATCH_ADD) === self::BATCH_REMOVE;

            if ($field === 'category_id' && $listRefusals === [] && $commands[$field] !== [''] && !$removing) {
                $tree = RecordPickerPolicy::categoryTree();
                $refused = [];

                foreach ($pks as $id) {
                    $held = AlfaHelper::getAssocsFromDb($id, '#__alfa_items_categories', 'item_id', 'category_id');
                    $refused += RecordPickerPolicy::refusedNewCategories(posted: $commands[$field], stored: (array) $held, tree: $tree);
                }

                if ($refused !== []) {
                    $refusals[] = new Refusal(code: 'refused', sentence: RecordPickerPolicy::categoryRefusal(refused: $refused), pointer: '/batch/category_id');
                }
            }

            // A manufacturer or a label newly given must be one its picker offers: never one archived or in the trash.
            if (isset(self::BATCH_NEW_CHOICES[$field]) && $listRefusals === [] && $commands[$field] !== [''] && !$removing) {
                [$junction, $column, $label, $langPk] = self::BATCH_NEW_CHOICES[$field];
                $reasons = RecordPickerPolicy::reasonsOf(db: $this->alfaDriver(), table: $table, ids: $commands[$field]);
                $refused = [];

                foreach ($pks as $id) {
                    $refused += RecordPickerPolicy::refusedNew(
                        posted: $commands[$field],
                        stored: (array) AlfaHelper::getAssocsFromDb($id, $junction, 'item_id', $column),
                        reasonOf: static fn (int $recordId): ?string => \array_key_exists($recordId, $reasons) ? $reasons[$recordId] : RecordPickerPolicy::MISSING,
                    );
                }

                if ($refused !== []) {
                    $refusals[] = new Refusal(
                        code: 'refused',
                        sentence: RecordPickerPolicy::refusalOf(field: rtrim(Text::_($label), ': '), refused: $refused, names: self::recordNames(table: $table, langPk: $langPk, ids: array_keys($refused))),
                        pointer: '/batch/' . $field,
                    );
                }
            }
        }

        // The main category, and what the categories' action leaves each product: judged once the lists are.
        if ($refusals === []) {
            [$this->batchMain, $planRefusals] = $this->batchCategoryPlan(commands: $commands, action: $this->batchActions['category_id'], pks: $pks);
            array_push($refusals, ...$planRefusals);

            // The main category alone runs the categories' command: it names no list of its own.
            if ($this->batchMain > 0 && !\array_key_exists('category_id', $commands)) {
                $commands['category_id'] = [''];
            }
        }

        $adding = \array_key_exists('label_add', $commands) && $commands['label_add'] !== [''];
        [$this->batchLabelPlace, $placeRefusals] = self::batchLabelPlaceOf(value: $commands['label_place'] ?? null, adding: $adding);

        return [$commands, [...$refusals, ...$placeRefusals]];
    }

    /**
     * What the batch does with one of the products' lists (category_action, manufacturer_action): add, remove or
     * replace, required whenever the batch sends the list (left out otherwise).
     *
     * @param string $field The action's field.
     * @param mixed $value Its value.
     * @param bool $required Whether the batch sends the list.
     *
     * @return array{0: string, 1: list<Refusal>}
     *
     * @since  3.0.0
     */
    private static function batchListAction(string $field, mixed $value, bool $required): array
    {
        if (($value === null || $value === '') && !$required) {
            return [self::BATCH_ADD, []];
        }

        if (!\is_string($value) || !\in_array($value, [self::BATCH_ADD, self::BATCH_REMOVE, self::BATCH_REPLACE], true)) {
            return [self::BATCH_ADD, [new Refusal(code: 'invalid', sentence: Text::sprintf('COM_ALFA_BATCH_ACTION_SEND', $field), pointer: '/batch/' . $field)]];
        }

        return [$value, []];
    }

    /**
     * What the batch does with each product's categories and its main category, judged before anything is written:
     * category_main a category (a whole number above 0, or its digits), one the category picker offers when a product
     * does not have it, or empty for each product's own; never among the categories a remove takes away. A main
     * category is always among a product's categories (the batch adds it when it is missing), so a remove or a replace
     * that would leave a product without its main category, and gives none, is refused, naming the products.
     *
     * @param array $commands The batch, its lists already judged.
     * @param string $action The categories' action.
     * @param list<int> $pks The products.
     *
     * @return array{0: int, 1: list<Refusal>} The main category, 0 for each product's own, and the refusals.
     *
     * @since  3.0.0
     */
    private function batchCategoryPlan(array $commands, string $action, array $pks): array
    {
        $given = 0;
        $sent = $commands['category_main'] ?? null;

        if ($sent !== null && $sent !== '' && $sent !== 0 && $sent !== '0') {
            $main = self::batchId(value: $sent);

            if ($main === null) {
                return [0, [new Refusal(code: 'invalid', sentence: Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_SEND'), pointer: '/batch/category_main')]];
            }

            if ($this->batchRowsOf(table: '#__alfa_categories', ids: [$main]) === []) {
                return [0, [new Refusal(code: 'not_found', sentence: Text::sprintf('COM_ALFA_BATCH_NO_RECORD', $main), pointer: '/batch/category_main')]];
            }

            $given = $main;
        }

        $listed = \array_key_exists('category_id', $commands) && $commands['category_id'] !== [''] ? array_map('intval', (array) $commands['category_id']) : [];

        // A batch that names no category and no main category leaves every product's as it is.
        if ($listed === [] && $given === 0) {
            return [0, []];
        }

        if ($given > 0 && $action === self::BATCH_REMOVE && \in_array($given, $listed, true)) {
            return [0, [new Refusal(code: 'refused', sentence: Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_REMOVED'), pointer: '/batch/category_main')]];
        }

        $tree = RecordPickerPolicy::categoryTree(db: $this->alfaDriver());
        $mains = $this->batchMainsOf(pks: $pks);
        $refusedNew = [];
        $losing = [];

        foreach ($this->batchListsAfter(listField: 'category_id', pks: $pks, action: $action, listed: $listed) as $id => [$held, $after]) {
            $main = $mains[$id] ?? 0;

            if ($given > 0) {
                $refusedNew += RecordPickerPolicy::refusedNewCategories(posted: [$given], stored: $held, tree: $tree);
            }

            if ($given === 0 && $main > 0 && \in_array($main, $held, true) && !\in_array($main, $after, true)) {
                $losing[] = $id;
            }
        }

        $refusals = [];

        if ($refusedNew !== []) {
            $refusals[] = new Refusal(code: 'refused', sentence: RecordPickerPolicy::categoryRefusal(refused: $refusedNew), pointer: '/batch/category_main');
        }

        if ($losing !== []) {
            $names = self::recordNames(table: '#__alfa_items', langPk: 'id_item', ids: $losing);
            $named = array_map(static fn (int $id): string => ($names[$id] ?? '') !== '' ? $names[$id] . ' (' . $id . ')' : (string) $id, $losing);
            $refusals[] = new Refusal(code: 'refused', sentence: Text::sprintf('COM_ALFA_BATCH_CATEGORY_MAIN_TAKEN', implode(', ', $named)), pointer: '/batch/category_main');
        }

        return [$given, $refusals];
    }

    /**
     * Each product's main category (id_category_default, 0 for none), by product id.
     *
     * @param list<int> $pks The products.
     *
     * @return array<int, int>
     *
     * @since  3.0.0
     */
    private function batchMainsOf(array $pks): array
    {
        $ids = array_values(array_filter(array_map('intval', $pks), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return [];
        }

        $db = $this->alfaDriver();

        return array_map('intval', KeyedColumn::read(
            db: $db,
            query: $db->getQuery(true)->select($db->quoteName(['id', 'id_category_default']))->from($db->quoteName('#__alfa_items'))->whereIn($db->quoteName('id'), $ids),
            key: 'id',
            column: 'id_category_default',
        ));
    }

    /**
     * One of the products' lists (BATCH_LISTS: their categories, their manufacturers) before and after the batch's action
     * on it, by product id: the records listed added, taken away, or put in place of the ones the product has; on a
     * replace, a record it has that the list's picker does not offer (archived, in the trash, or inside such a
     * category; gone) stays with it, as the product form keeps it (RecordPickerPolicy).
     *
     * @param string $listField The list's batch field (category_id, manufacturer_id).
     * @param list<int> $pks The products.
     * @param string $action The batch's action on the list.
     * @param list<int> $listed The records the batch lists.
     *
     * @return array<int, array{0: list<int>, 1: list<int>}> By product: [what it has, what it will have].
     *
     * @since  3.0.0
     */
    private function batchListsAfter(string $listField, array $pks, string $action, array $listed): array
    {
        ['junction' => $junction, 'column' => $column, 'table' => $table] = self::BATCH_LISTS[$listField];
        $held = [];

        foreach (array_values(array_filter(array_map('intval', $pks), static fn (int $id): bool => $id > 0)) as $id) {
            $held[$id] = array_values(array_unique(array_map('intval', (array) AlfaHelper::getAssocsFromDb($id, $junction, 'item_id', $column))));
        }

        $offered = [];

        if ($action === self::BATCH_REPLACE && $held !== []) {
            $all = array_values(array_unique(array_merge([], ...array_values($held))));

            if ($all !== []) {
                $db = $this->alfaDriver();
                $tree = $listField === 'category_id' ? RecordPickerPolicy::categoryTree(db: $db) : [];
                $reasons = $listField === 'category_id' ? [] : RecordPickerPolicy::reasonsOf(db: $db, table: $table, ids: $all);

                foreach ($all as $id) {
                    $reason = $listField === 'category_id'
                        ? RecordPickerPolicy::categoryReason(id: $id, tree: $tree)
                        : (\array_key_exists($id, $reasons) ? $reasons[$id] : RecordPickerPolicy::MISSING);
                    $offered[$id] = RecordPickerPolicy::offered($reason);
                }
            }
        }

        $lists = [];

        foreach ($held as $id => $has) {
            $after = $listed === [] ? $has : match ($action) {
                self::BATCH_REMOVE => array_diff($has, $listed),
                self::BATCH_REPLACE => [...$listed, ...array_filter($has, static fn (int $record): bool => !($offered[$record] ?? false))],
                default => [...$has, ...$listed],
            };
            $lists[$id] = [$has, array_values(array_unique(array_map('intval', $after)))];
        }

        return $lists;
    }

    /**
     * Where the batch puts the labels it adds, label_place {"corner": "top-left", "list_slot": "", "item_slot": ""}: each
     * a corner or a place the dialog offers, or empty (null or left out) for the label's own; naming one only beside
     * label_add.
     *
     * @param mixed $value The field's value.
     * @param bool $adding Whether the batch adds labels.
     *
     * @return array{0: array{corner: string|null, list_slot: string|null, item_slot: string|null}, 1: list<Refusal>}
     *
     * @since  3.0.0
     */
    private static function batchLabelPlaceOf(mixed $value, bool $adding): array
    {
        $place = ['corner' => null, 'list_slot' => null, 'item_slot' => null];

        if ($value === null) {
            return [$place, []];
        }

        if (!\is_array($value) || ($value !== [] && array_is_list($value))) {
            return [$place, [new Refusal(code: 'invalid', sentence: Text::_('COM_ALFA_BATCH_LABEL_PLACE_OBJECT'), pointer: '/batch/label_place')]];
        }

        $refusals = [];
        $named = false;

        foreach (array_keys($value) as $key) {
            if (!\array_key_exists((string) $key, $place)) {
                $refusals[] = new Refusal(code: 'invalid', sentence: Text::_('COM_ALFA_BATCH_LABEL_PLACE_KEY'), pointer: '/batch/label_place/' . $key);
            }
        }

        foreach (array_keys($place) as $key) {
            $sent = $value[$key] ?? null;

            if ($sent === null || $sent === '') {
                continue;
            }

            $named = true;
            $kept = \is_string($sent) ? ItemLabels::choice(corner: $sent, listSlot: $sent, itemSlot: $sent)[$key] : null;

            if ($kept === null) {
                $refusals[] = new Refusal(code: 'invalid', sentence: Text::_($key === 'corner' ? 'COM_ALFA_BATCH_LABEL_CORNER' : 'COM_ALFA_BATCH_LABEL_SLOT'), pointer: '/batch/label_place/' . $key);

                continue;
            }

            $place[$key] = $kept;
        }

        if ($named && !$adding) {
            $refusals[] = new Refusal(code: 'invalid', sentence: Text::_('COM_ALFA_BATCH_LABEL_PLACE_ALONE'), pointer: '/batch/label_place');
        }

        return [$place, $refusals];
    }

    /**
     * Batch command: set the allowed users for each selected item in the
     * #__alfa_items_users join table.
     *
     * @param array $value The user ids to assign (single empty value = no change).
     * @param array $pks The item ids being processed.
     * @param array $contexts The context for each item.
     *
     * @return bool True on success.
     *
     * @since  1.0.0
     */
    protected function batchUser($value, $pks, $contexts)
    {
        $app = Factory::getApplication();

        if (sizeof($value) == 1 && $value[0] == '') {
            $app->enqueueMessage(Text::_('COM_ALFA_USERS_NOT_CHANGED'), 'info');

            return true;
        }

        foreach ($pks as $id) {
            AlfaHelper::setAssocsToDb($id, $value, '#__alfa_items_users', 'item_id', 'user_id');
        }

        // ONE event for the whole batch, not one per item: a consumer holding a
        // materialised copy wants the set so it can bulk-update.
        VisibilityNotifier::changed(itemIds: $pks);

        $app->enqueueMessage(Text::_('COM_ALFA_USERS_SET_SUCCESSFULLY'), 'info');

        return true;
    }

    /**
     * Batch command: set the allowed user groups for each selected item in the
     * #__alfa_items_usergroups join table.
     *
     * @param array $value The usergroup ids to assign (single empty value = no change).
     * @param array $pks The item ids being processed.
     * @param array $contexts The context for each item.
     *
     * @return bool True on success.
     *
     * @since  1.0.0
     */
    protected function batchUserGroup($value, $pks, $contexts)
    {
        $app = Factory::getApplication();

        if (sizeof($value) == 1 && $value[0] == '') {
            $app->enqueueMessage(Text::_('COM_ALFA_USERGROUP_NOT_CHANGED'), 'info');

            return true;
        }

        foreach ($pks as $id) {
            AlfaHelper::setAssocsToDb($id, $value, '#__alfa_items_usergroups', 'item_id', 'usergroup_id');
        }

        VisibilityNotifier::changed(itemIds: $pks);

        $app->enqueueMessage(Text::_('COM_ALFA_USERGROUP_SET_SUCCESSFULLY'), 'info');

        return true;
    }

    /**
     * Batch command: the manufacturers of each checked product, by the batch's action (add, remove or replace: judged
     * with the batch's other values), an archived or trashed manufacturer a product has staying with it on a replace
     * (batchListsAfter()).
     *
     * @param array $value The manufacturer ids the batch lists (a single empty value: none).
     * @param array $pks The item ids being processed.
     * @param array $contexts The context for each item.
     *
     * @return bool True on success.
     *
     * @since  1.0.0
     */
    protected function batchManufacturer($value, $pks, $contexts)
    {
        $app = Factory::getApplication();
        $listed = array_values(array_filter(array_map('intval', (array) $value), static fn (int $id): bool => $id > 0));
        $action = $this->batchActions['manufacturer_id'];

        if ($listed === []) {
            $app->enqueueMessage(Text::_('COM_ALFA_MANUFACTURERS_NOT_CHANGED'), 'info');

            return true;
        }

        // The batch rule: every item marked owed its rebuild by one statement and written in the same
        // transaction, so a catalogue job sees a mark only with its change; then rebuilt per chunk under its locks with
        // its mark cleared, so a request that stops after the commit leaves each item not yet rebuilt marked.
        $db = $this->alfaDriver();
        $db->transactionStart(asSavepoint: true);

        try {
            ProjectionManager::mark(itemIds: $pks);
            // The brand is in the products' search words when the shop's search covers brand names: owed with the change.
            if (SearchScope::fromConfig()->manufacturers) {
                WordIndex::owe(itemIds: $pks);
            }

            foreach ($this->batchListsAfter(listField: 'manufacturer_id', pks: array_map('intval', $pks), action: $action, listed: $listed) as $id => [, $after]) {
                AlfaHelper::setAssocsToDb($id, $after, '#__alfa_items_manufacturers', 'item_id', 'manufacturer_id');
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        // Manufacturer ids and per-language names are copied into every item's
        // search document, so the set membership change must be projected: now, or
        // by the background work when the work policy leaves it there.
        if (!(new ProjectionManager())->syncItems($pks)) {
            $this->alfaSayCatalogueFollows();
        }

        $app->enqueueMessage(Text::_(match ($action) {
            self::BATCH_REMOVE => 'COM_ALFA_BATCH_MANUFACTURERS_REMOVED',
            self::BATCH_REPLACE => 'COM_ALFA_BATCH_MANUFACTURERS_REPLACED',
            default => 'COM_ALFA_BATCH_MANUFACTURERS_ADDED',
        }), 'info');

        return true;
    }

    /**
     * Batch command: give the selected products these labels (the Products list's batch), in the corner and at the
     * places of the card and of the product page the batch chose, each else the label's own. A product that already
     * ticks one keeps its row, and takes the corner or the places the batch chose; what the batch left as the label's
     * stays its own choice.
     *
     * @param array $value The label ids to add (a single empty value = no change).
     * @param array $pks The item ids being processed.
     * @param array $contexts The context for each item.
     *
     * @return bool True on success.
     *
     * @since  3.0.0
     */
    protected function batchLabelAdd($value, $pks, $contexts)
    {
        $labelIds = array_values(array_filter(array_map('intval', (array) $value), static fn (int $id): bool => $id > 0));

        if ($labelIds === []) {
            return true;
        }

        $itemIds = array_map('intval', $pks);
        $db = $this->alfaDriver();
        $db->transactionStart(asSavepoint: true);

        try {
            ItemLabels::add(db: $db, itemIds: $itemIds, rows: array_fill_keys($labelIds, $this->batchLabelPlace));
            ItemLabels::place(
                db: $db,
                itemIds: $itemIds,
                labelIds: $labelIds,
                corner: $this->batchLabelPlace['corner'],
                listSlot: $this->batchLabelPlace['list_slot'],
                itemSlot: $this->batchLabelPlace['item_slot'],
            );
            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        Factory::getApplication()->enqueueMessage(Text::_('COM_ALFA_ITEMS_LABELS_ADDED'), 'info');

        return true;
    }

    /**
     * Batch command: take these labels off the selected products (the Products list's batch).
     *
     * @param array $value The label ids to remove (a single empty value = no change).
     * @param array $pks The item ids being processed.
     * @param array $contexts The context for each item.
     *
     * @return bool True on success.
     *
     * @since  3.0.0
     */
    protected function batchLabelRemove($value, $pks, $contexts)
    {
        $labelIds = array_values(array_filter(array_map('intval', (array) $value), static fn (int $id): bool => $id > 0));

        if ($labelIds === []) {
            return true;
        }

        ItemLabels::remove(db: $this->alfaDriver(), itemIds: array_map('intval', $pks), labelIds: $labelIds);
        Factory::getApplication()->enqueueMessage(Text::_('COM_ALFA_ITEMS_LABELS_REMOVED'), 'info');

        return true;
    }

    /**
     * The refusal of a save that would newly choose records their picker does not offer (RecordPickerPolicy): one
     * archived, in the trash or gone that the product does not hold; null when the save may go on.
     *
     * @param string $label The language key of the field's label.
     * @param string $table The records' table.
     * @param string $langPk The primary column of its language tables.
     * @param array $posted The ids the save asks for.
     * @param array $stored The ids the product holds now.
     *
     * @since  3.0.0
     */
    private static function newChoiceRefusal(string $label, string $table, string $langPk, array $posted, array $stored): ?string
    {
        $reasons = RecordPickerPolicy::reasonsOf(db: Factory::getContainer()->get('DatabaseDriver'), table: $table, ids: $posted);
        $refused = RecordPickerPolicy::refusedNew(
            posted: $posted,
            stored: $stored,
            reasonOf: static fn (int $id): ?string => \array_key_exists($id, $reasons) ? $reasons[$id] : RecordPickerPolicy::MISSING,
        );

        return $refused === [] ? null : RecordPickerPolicy::refusalOf(
            field: Text::_($label),
            refused: $refused,
            names: self::recordNames(table: $table, langPk: $langPk, ids: array_keys($refused)),
        );
    }

    /**
     * The names of records in the default content language, by id: a record without one is left out.
     *
     * @param string $table The records' table (#__alfa_manufacturers, #__alfa_labels).
     * @param string $langPk The primary column of its language tables (id_manufacturer, id_label).
     * @param int[] $ids The records.
     *
     * @return array<int, string>
     *
     * @since  3.0.0
     */
    private static function recordNames(string $table, string $langPk, array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return [];
        }

        $db = Factory::getContainer()->get('DatabaseDriver');

        return array_map('strval', KeyedColumn::read(
            db: $db,
            query: $db->getQuery(true)
                ->select($db->quoteName([$langPk, 'name']))
                ->from($db->quoteName($table . '_' . MultilingualHelper::getDefaultLanguageTag()))
                ->whereIn($db->quoteName($langPk), $ids),
            key: $langPk,
            column: 'name',
        ));
    }

    /**
     * Batch command: the categories of each checked product, by the batch's action (add, remove or replace: judged with
     * the batch's other values, batchCategoryPlan()), and its main category: the one the batch gives, else its own; a
     * main category is always among a product's categories, added when it is missing. An archived or trashed category
     * a product has stays with it on a replace. Then the cache of every category the products had or have is cleared.
     *
     * @param array $value The category ids the batch lists (a single empty value: none).
     * @param array $pks The item ids being processed.
     * @param array $contexts The context for each item.
     *
     * @return bool True on success.
     *
     * @since  1.0.0
     */
    protected function batchCategory($value, $pks, $contexts)
    {
        $app = Factory::getApplication();
        $listed = array_values(array_filter(array_map('intval', (array) $value), static fn (int $id): bool => $id > 0));
        $action = $this->batchActions['category_id'];
        $main = $this->batchMain;

        if ($listed === [] && $main === 0) {
            $app->enqueueMessage(Text::_('COM_ALFA_CATEGORIES_NOT_CHANGED'), 'info');

            return true;
        }

        // The batch rule, as batchManufacturer(): the marks by one statement, committed with the write.
        $db = $this->alfaDriver();
        $affectedCategories = [...$listed, $main];
        $db->transactionStart(asSavepoint: true);

        try {
            ProjectionManager::mark(itemIds: $pks);
            // The categories are in the products' search words when the shop's search covers category names.
            if (SearchScope::fromConfig()->categories) {
                WordIndex::owe(itemIds: $pks);
            }

            $mains = $this->batchMainsOf(pks: array_map('intval', $pks));

            foreach ($this->batchListsAfter(listField: 'category_id', pks: array_map('intval', $pks), action: $action, listed: $listed) as $id => [$held, $after]) {
                $ownMain = $mains[$id] ?? 0;
                $keptMain = $main > 0 ? $main : $ownMain;

                // The main category is among the product's categories.
                if ($keptMain > 0 && !\in_array($keptMain, $after, true)) {
                    $after[] = $keptMain;
                }

                $affectedCategories = [...$affectedCategories, ...$held];
                AlfaHelper::setAssocsToDb($id, $after, '#__alfa_items_categories', 'item_id', 'category_id');

                if ($main > 0 && $main !== $ownMain) {
                    $db->setQuery(
                        $db->getQuery(true)
                            ->update($db->quoteName('#__alfa_items'))
                            ->set($db->quoteName('id_category_default') . ' = :main')
                            ->where($db->quoteName('id') . ' = :id')
                            ->bind(':main', $main, ParameterType::INTEGER)
                            ->bind(':id', $id, ParameterType::INTEGER),
                    )->execute();
                }
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        foreach (array_unique($affectedCategories) as $catId) {
            if ($catId > 0) {
                CategoryHelper::clearCache($catId);
            }
        }

        // The item's categories feed its search document facets AND, through the
        // default category, its inherited audience. One call for the whole batch,
        // now or by the background work when the work policy leaves it there.
        if (!(new ProjectionManager())->syncItems($pks)) {
            $this->alfaSayCatalogueFollows();
        }
        VisibilityNotifier::changed(itemIds: $pks);

        if ($listed !== []) {
            $app->enqueueMessage(Text::_(match ($action) {
                self::BATCH_REMOVE => 'COM_ALFA_BATCH_CATEGORIES_REMOVED',
                self::BATCH_REPLACE => 'COM_ALFA_BATCH_CATEGORIES_REPLACED',
                default => 'COM_ALFA_BATCH_CATEGORIES_ADDED',
            }), 'info');
        }

        if ($main > 0) {
            $app->enqueueMessage(Text::_('COM_ALFA_BATCH_CATEGORY_MAIN_SET'), 'info');
        }

        return true;
    }

    /**
     * Prepare a form this model loads: the rows of the product's own labels get the look's fields of label_look.xml
     * (LabelLook::rows()) before anything reads them, then the forms' preparation of every Alfa edit form.
     *
     * @param Form $form The form.
     * @param mixed $data The data expected for the form.
     * @param string $group The plugin group to import.
     *
     * @since  3.0.0
     */
    protected function preprocessForm(Form $form, $data, $group = 'content')
    {
        LabelLook::rows(form: $form, field: 'own_labels');

        parent::preprocessForm($form, $data, $group);
    }

    /**
     * Build the item edit form (com_alfa.item).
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

        $this->applyLowStockVisibility(form: $form);
        $this->applyStockActionGlobalLabel(form: $form);
        $this->showShopStockMessages(form: $form);
        $this->offerNewLabelCorner(form: $form);
        $this->describeNewUntil(form: $form);
        $this->showQuantityRulesExactly(form: $form);

        // Feature plugins (`alfa` group, imported at component boot) inject
        // their fieldsets here; a new fieldset automatically becomes its own
        // tab in the item editor. No listeners = the form as-is (core stands
        // alone). Never blocks form building.
        try {
            $event = new ItemPrepareFormEvent('onItemPrepareForm', [
                'form' => $form,
                'data' => $data,
                'itemId' => (int) ($data['id'] ?? $this->getState($this->getName() . '.id', 0)),
            ]);

            // A display phase (broadcast, isolated): a listener that throws is logged and the next one runs.
            $plugins = AlfaPluginHelper::get();
            $plugins->importGroup('alfa');
            $plugins->dispatchIsolated($event);
        } catch (Throwable $e) {
            Log::add(
                entry:    'onItemPrepareForm listener failed: ' . ErrorText::of($e) . "\n" . $e->getTraceAsString(),
                priority: Log::ERROR,
                category: 'com_alfa',
            );
        }

        return $form;
    }

    /**
     * Reconciles the low-stock fields' `showon` with what "empty" now means.
     *
     * `stock_low` carries `useglobal="true"`, so an empty item value reads
     * "inherit the shop-wide threshold", NOT "this product has none". The two
     * dependent fields (the notify switch and the low-stock message) are
     * gated by `showon="stock_low!:"`, which sees only the raw input and so
     * hid them on precisely the products that DO have an active threshold:
     * every product inheriting a configured global. The merchant could reach
     * them only by retyping the global into the field, which then broke the
     * inheritance it was meant to express.
     *
     * The effective threshold is a server-side fact, so the condition is
     * decided here: with a global configured, low stock is active unless the
     * merchant overrides it, and only the untracked-stock gate remains; with
     * no global, empty genuinely means "none" and the threshold gate stands
     * alongside it.
     *
     * @param Form $form The item form to adjust in place.
     *
     *
     * @since  2.0.0
     */
    private function applyLowStockVisibility(Form $form): void
    {
        $globalThreshold = (float) ComponentHelper::getParams('com_alfa')->get('stock_low', 5);

        // Untracked stock can never cross a threshold, so the whole cluster
        // follows manage_stock exactly like backorders and safety stock do.
        $condition = $globalThreshold > 0 ? 'manage_stock:1' : 'manage_stock:1[AND]stock_low!:';

        foreach (['low_stock_notify', 'stock_low_message'] as $dependent) {
            $form->setFieldAttribute(name: $dependent, attribute: 'showon', value: $condition);
        }
    }

    /**
     * Names the shop-wide default inside `stock_action`'s inherit option.
     *
     * `stock_action` cannot use Joomla's `useglobal`: it already owns an
     * inherit sentinel of its own ({@see StockVisibilityPolicy::ACTION_INHERIT},
     * `-1`), and `useglobal` would prepend a SECOND option (value `''`) with
     * the very same meaning. Worse, that blank cast to the `tinyint` column
     * lands as `0` = "No action", a different behaviour written silently.
     *
     * So the sentinel keeps its value and borrows only the wording: the option
     * is relabelled with Joomla's own "Use Global (x)" string, naming whatever
     * the shop is currently set to. One option, one meaning, no schema change.
     * A variant's window names it the same ({@see ItemFieldsAdminHelper::stockActionGlobalText()}):
     * a variant that stores `-1` skips its product and follows the shop too
     * (VariantHelper::overlay()), and its own "As the product" choice is the
     * one that follows the product.
     *
     * @param Form $form The item form to adjust in place.
     *
     *
     * @since  2.0.0
     */
    private function applyStockActionGlobalLabel(Form $form): void
    {
        $xml = $form->getXml();

        if (!$xml) {
            return;
        }

        $inherit = $xml->xpath('//field[@name="stock_action"]/option[@value="' . StockVisibilityPolicy::ACTION_INHERIT . '"]');
        $global = ItemFieldsAdminHelper::stockActionGlobalText(options: array_map(
            static fn (SimpleXMLElement $option): object => (object) ['value' => (string) $option['value'], 'text' => (string) $option],
            $xml->xpath('//field[@name="stock_action"]/option') ?: [],
        ));

        if ($inherit && $global !== null) {
            $inherit[0][0] = $global;
        }
    }

    /**
     * States the shop's stock messages under the product's own.
     *
     * An empty product message shows the shop's (Options), and an editor holds no placeholder, so the shop's text is
     * named under each editor instead: plain and short, the HTML left out. The form instance is changed, not the XML
     * file: the variant Studio reads that file too, and a variant's empty message is the product's, not the shop's.
     *
     * @param Form $form The item form to adjust in place.
     *
     * @since  3.0.0
     */
    private function showShopStockMessages(Form $form): void
    {
        $params = ComponentHelper::getParams('com_alfa');

        foreach (['stock_low_message', 'stock_zero_message'] as $name) {
            // A form the model already handed out keeps its line: it is not added twice.
            if ((string) $form->getFieldAttribute(name: $name, attribute: 'type') === '' || (string) $form->getFieldAttribute(name: $name, attribute: 'translateDescription') === 'false') {
                continue;
            }

            $stored = (string) $params->get($name, ComponentOptions::defaults()[$name] ?? '');
            $shop = (string) HTMLHelper::_('string.truncate', $stored, 160, true, false);
            $line = $shop === ''
                ? Text::_('COM_ALFA_ITEM_STOCK_MESSAGE_SHOP_DEFAULT_NONE')
                : Text::sprintf('COM_ALFA_ITEM_STOCK_MESSAGE_SHOP_DEFAULT', htmlspecialchars($shop, ENT_QUOTES, 'UTF-8'));

            $form->setFieldAttribute(name: $name, attribute: 'description', value: Text::_((string) $form->getFieldAttribute(name: $name, attribute: 'description'))
                . '<span class="d-block">' . $line . '</span>');
            $form->setFieldAttribute(name: $name, attribute: 'translateDescription', value: 'false');
        }
    }

    /**
     * Offers the New label's corner on the product's Labels tab only while the label sits in the image somewhere.
     *
     * The label's places are the shop's (Options, General, Products) and may change with the display settings, the
     * layout or the template, so the product's New choice names none of them. The corner's first choice names the
     * corner the label keeps. A product's corner stays stored while the field is not offered.
     *
     * @param Form $form The item form to adjust in place.
     *
     * @since  3.0.0
     */
    private function offerNewLabelCorner(Form $form): void
    {
        // A form the model already handed out without the field keeps it out.
        if ((string) $form->getFieldAttribute(name: 'new_label_corner', attribute: 'type') === '') {
            return;
        }

        $label = Labels::newLabel();

        if ($label->inImage()) {
            $form->setFieldAttribute(name: 'new_label_corner', attribute: 'inherit', value: $label->corner->value);
        } else {
            $form->removeField(name: 'new_label_corner');
        }
    }

    /**
     * States under New until what the product counts as new for without a date of its own: the shop's days (Options,
     * General, Products), else none.
     *
     * The line is the product's state now, not a description of the field, so it stands on a line of its own, set apart.
     *
     * @param Form $form The item form to adjust in place.
     *
     * @since  3.0.0
     */
    private function describeNewUntil(Form $form): void
    {
        $name = NewProducts::UNTIL_COLUMN;

        // Read on the item screen only: a REST write builds the form to filter what it sends. A form the model already
        // handed out keeps its line: it is not added twice.
        if (!Factory::getApplication()->isClient('administrator')
            || (string) $form->getFieldAttribute(name: $name, attribute: 'type') === ''
            || (string) $form->getFieldAttribute(name: $name, attribute: 'translateDescription') === 'false') {
            return;
        }

        $shopDays = NewProducts::days();
        $line = $shopDays > 0 ? Text::plural('COM_ALFA_ITEM_NEW_UNTIL_EMPTY_SHOP', $shopDays) : Text::_('COM_ALFA_ITEM_NEW_UNTIL_EMPTY_NONE');

        $form->setFieldAttribute(name: $name, attribute: 'description', value: Text::_((string) $form->getFieldAttribute(name: $name, attribute: 'description'))
            . '<span class="d-block mt-1 fst-italic">' . htmlspecialchars($line, ENT_QUOTES, 'UTF-8') . '</span>');
        $form->setFieldAttribute(name: $name, attribute: 'translateDescription', value: 'false');
    }

    /**
     * Shows the quantity rules bound to the form exactly, without trailing zeros.
     *
     * The rules are stored as exact decimals with eight places, and the item keeps
     * them that way for every other reader. On the form, a bound value the exact
     * parser accepts is shown in its shortest exact form ('2.5' for 2.50000000); a
     * value it refuses, such as an entry kept for correction after a refused save,
     * is shown as it was typed.
     *
     * @param Form $form The item form, with its data bound.
     *
     *
     * @since  2.0.0
     */
    private function showQuantityRulesExactly(Form $form): void
    {
        foreach (self::QUANTITY_RULES as $rule) {
            $exact = QuantityDecimal::parse(value: $form->getValue(name: $rule));

            if ($exact !== null) {
                $form->setValue(name: $rule, value: QuantityDecimal::display(a: $exact));
            }
        }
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
        $data = \Alfa\Component\Alfa\Administrator\Helper\KeptPost::forRecord(
            stateKey: 'com_alfa.edit.item.data',
            recordId: (int) $this->getState($this->getName() . '.id'),
        );

        if (empty($data)) {
            $data = $this->getItem();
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
        $pk = (!empty($pk)) ? $pk : (int) $this->getState($this->getName() . '.id');

        if (isset($this->item[$pk])) {
            return $this->item[$pk];
        }

        if ($item = parent::getItem($pk)) {
            $meta_data = json_decode($item->meta_data ?? '{}');
            $item->robots = $meta_data->robots ?? '';

            // Decoded for form binding (the layouts field group); Table re-encodes on save.
            $item->layouts = json_decode($item->layouts ?: '{}', true) ?: [];

            $item->prices = $this->getPrices($item->id);

            $item->categories = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_items_categories', 'item_id', 'category_id');
            $item->manufacturers = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_items_manufacturers', 'item_id', 'manufacturer_id');

            $item->allowedUsers = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_items_users', 'item_id', 'user_id');
            $item->allowedUserGroups = AlfaHelper::getAssocsFromDb($item->id, '#__alfa_items_usergroups', 'item_id', 'usergroup_id');

            // The shipping and payment methods the product is shipped and paid with ([] for every method), and the
            // choice its form shows for each.
            foreach (MethodKind::cases() as $kind) {
                $item->{$kind->listName()} = ItemMethods::forItems($this->getDatabase(), $kind, [(int) $item->id])[(int) $item->id]->item ?? [];
                $item->{$kind->scopeName()} = ItemMethods::productChoice($item->{$kind->listName()});
            }

            // The related products, in their order, as the Related tab's rows.
            $item->related = RelatedItems::rows(db: $this->getDatabase(), itemId: (int) $item->id);

            // The product's labels (ItemLabels): the Labels tab's ticks with their choices (by label id: on, hidden,
            // corner, item_slot), the New label's corner and its own labels, each with its period (label_settings). Its
            // choice for the New label is a column of the row (new_label). The labels it turns off where their
            // categories would show them are stated apart too, as the REST API reads and writes them (hidden_labels).
            $labelRows = ItemLabels::rowsOf(db: $this->getDatabase(), itemIds: [(int) $item->id]);
            $item->{ItemLabels::HIDDEN_FIELD} = $labelRows['hidden'][(int) $item->id] ?? [];
            $item->labels = ItemLabels::formValue(rows: $labelRows['ticks'][(int) $item->id] ?? [], hidden: $item->{ItemLabels::HIDDEN_FIELD});
            $labelSettings = ItemLabels::settingsOf($item->label_settings ?? null);
            $item->new_label_corner = $labelSettings['new']['corner'];
            $item->own_labels = $labelSettings['own'];

            // The product's own page sections, as the Sections tab's rows.
            $item->sections = ItemSections::rows(db: $this->getDatabase(), itemId: (int) $item->id);

            // get media origin (cat, man, item...)
            $item->medias = MediaHelper::getMediaData(
                origin: $this->name,
                itemIDs: $item->id,
            );
        }

        $this->item[$pk] = $item;

        return $item;
    }

    /**
     * The stock figures a write states, kept only when its caller named them (one rule for every writer, the REST
     * update included): a stock figure is an instruction to the inventory service, so one the caller did
     * not send (a figure backfilled from the stored row, as a PATCH or a read-modify-write does) is dropped, and the
     * derived available quantity and the edit form's rendering baseline are never taken from a caller.
     *
     * @api READ ONLY: an item write's data with the stock figures its caller did not name removed; hand save() the
     *      result.
     *
     * @param array<string, mixed> $data The write's data.
     * @param list<string> $sent The keys the caller named.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    public static function withoutUnsentStock(array $data, array $sent): array
    {
        foreach (['stock', 'inventory_stock'] as $key) {
            if (!\in_array($key, $sent, true)) {
                unset($data[$key]);
            }
        }

        unset($data['available_quantity'], $data['inventory_stock_baseline']);

        return $data;
    }

    /**
     * The state of the product's own prices the writer read, when it sent one ({@see self::expectPricesState()}).
     *
     * @since  3.0.0
     */
    private ?string $expectedPricesState = null;

    /**
     * Refuse the next save's prices when the product's own prices no longer have the state the writer read them in
     * ({@see PricesState::assertUnchanged()}): the save then throws PricesStateChanged, rolled back whole.
     *
     * @param string $state The state the writer read.
     *
     * @since  3.0.0
     */
    public function expectPricesState(string $state): void
    {
        $this->expectedPricesState = $state;
    }

    /**
     * The state of the product's stock the writer read, when it sent one ({@see self::expectStockState()}).
     *
     * @since  3.0.0
     */
    private ?string $expectedStockState = null;

    /**
     * Refuse the next save when the product's stock no longer has the state the writer read it in
     * ({@see StockState::assertUnchanged()}): the save then throws StockStateChanged, rolled back whole.
     *
     * @param string $state The state the writer read.
     *
     * @since  3.0.0
     */
    public function expectStockState(string $state): void
    {
        $this->expectedStockState = $state;
    }

    /**
     * The product the next save copies, when the REST API's copy names it ({@see self::expectCopyOf()}); 0 otherwise.
     *
     * @since  3.0.0
     */
    private int $copyOf = 0;

    /**
     * The next save makes a new product, a copy of that one (ItemWriteService::asCopyOf()), as the form's Save as Copy
     * makes it; the REST API's copy route names the original this way.
     *
     * @param int $originalId The product copied.
     *
     * @since  3.0.0
     */
    public function expectCopyOf(int $originalId): void
    {
        $this->copyOf = $originalId;
    }

    /**
     * The item screen's and the REST API's save: the request read into the item write (ItemWriteService), the one way
     * a product is saved; its refusals stay the model's errors and its warnings are queued as messages. A copy is the
     * product the REST API's copy names ({@see self::expectCopyOf()}), or the one the form's Save as Copy posts (task
     * save2copy with the original's id, as Joomla's forms post it).
     *
     * @param array $data The form data, validated.
     *
     * @return bool True on success, False on error.
     *
     * @since  1.0.0
     */
    public function save($data)
    {
        $input = Factory::getApplication()->getInput();
        $id = (int) ($data['id'] ?? 0);
        $uploaded = $input->files->get('jform');
        $write = ($id > 0 ? ItemWriteService::change(id: $id) : ItemWriteService::create())
            ->validated(data: $data, form: $input->post->get('jform', [], 'array'))
            ->files(files: $uploaded['uploads'] ?? [])
            ->combinationImages(files: $uploaded['combination_images'] ?? []);

        $copyOf = $this->copyOf > 0 ? $this->copyOf : (RequestScalar::cmd($input, 'task') === 'save2copy' ? RequestScalar::int($input, 'id') : 0);

        if ($copyOf > 0) {
            $write->asCopyOf(originalId: $copyOf);
        }

        if ($this->graph !== null) {
            ($this->graph)($write);
        }

        $this->written = $write->save(model: $this);

        foreach ($this->written->warnings as $warning) {
            Factory::getApplication()->enqueueMessage($warning['message'], $warning['type']);
        }

        return $this->written->saved;
    }

    /**
     * Store the images the variants grid's Image cells sent with the product's form, each as its variant's next image,
     * through the store the variant's own gallery is written by (MediaHelper::saveMedia(), origin combination). Only a
     * current variant of this product takes one: an id the product does not hold now (another product's variant, one
     * removed or archived) stores nothing and is said. A file that did not arrive whole is said and stored nowhere; a
     * file the store refuses (not an image of an allowed type, a plugin's refusal) is said by the store.
     *
     * @param int $itemId The product saved.
     * @param array $files The files as posted, by variant id.
     * @param ItemWriteService $write The write, for its warnings.
     *
     * @since  3.0.0
     */
    private function saveCombinationImages(int $itemId, array $files, ItemWriteService $write): void
    {
        $posted = [];

        foreach ($files as $combinationId => $file) {
            // A cell left empty posts no file.
            if ((int) $combinationId > 0 && \is_array($file) && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $posted[(int) $combinationId] = $file;
            }
        }

        if ($posted === [] || $itemId <= 0) {
            return;
        }

        $db = $this->alfaDriver();
        $own = array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__alfa_item_combinations'))
                ->where($db->quoteName('item_id') . ' = ' . $itemId)
                ->whereIn($db->quoteName('id'), array_keys($posted))
                ->where(CombinationState::currentSql(column: $db->quoteName('state'))),
        )->loadColumn() ?: []);

        foreach ($posted as $combinationId => $file) {
            if (!\in_array($combinationId, $own, true)) {
                $write->warn(msg: Text::sprintf('COM_ALFA_COMBINATION_IMAGE_NOT_VARIANT', $combinationId));

                continue;
            }

            if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || (string) ($file['tmp_name'] ?? '') === '') {
                $write->warn(msg: Text::sprintf(
                    'COM_ALFA_COMBINATION_IMAGE_NOT_STORED',
                    htmlspecialchars(InventoryUnitException::labelFor(itemId: $itemId, combinationId: $combinationId), ENT_QUOTES, 'UTF-8'),
                ));

                continue;
            }

            // After the images the variant has: its first when it has none, as its cell offered it.
            MediaHelper::saveMedia(
                mediaData:    ['new-0' => [
                    'source' => 'blob:dropped', 'thumbnail' => 'blob:dropped', 'alt' => '', 'type' => 'image',
                    'position' => \count(MediaHelper::getMediaData(origin: 'combination', itemIDs: $combinationId)),
                ]],
                droppedMedia: [$file],
                itemId:       $combinationId,
                mediaOrigin:  'combination',
            );
        }
    }

    /**
     * The product's graph a REST write sends with it (its item fields' values, options, specifications, combinations
     * and their stock): the steps laid on the write this model's save builds, so the product and its graph are saved
     * in one transaction ({@see ItemWriteService}).
     *
     * @param Closure(ItemWriteService): void $steps The steps.
     *
     * @since  3.0.0
     */
    public function expectGraph(Closure $steps): void
    {
        $this->graph = $steps;
    }

    /**
     * What the last save of this model came to, for a caller that reports it (the REST API's meta.warnings).
     *
     * @since  3.0.0
     */
    public function written(): ?ItemWriteResult
    {
        return $this->written;
    }

    /**
     * The item save, run by ItemWriteService::save().
     *
     * Extends the parent save() to also maintain the price index.
     *
     * CALL ORDER: the price index sync MUST be the very last step because
     * it reads all associated data committed in the steps before it:
     *
     *   0. the item's lock and mark - the rebuild owed, recorded before any write
     *   1. parent::save()           - writes the #__alfa_items row
     *   2. setPrices()              - writes #__alfa_items_prices rows
     *   3. setAssocsToDb() x 4     - writes categories, manufacturers, users, usergroups
     *   4. ProjectionManager        - reads everything above, writes every projection, clears the mark
     *
     * ONE TRANSACTION: steps 1 to 3, with the translations, media,
     * options, downloads, combinations, stock and the archive move, are committed
     * together, or rolled back together and the save answers false with the
     * sentence. Step 4, the category caches, the visibility event, onItemAfterSave
     * and the after-save events run at that commit, never after a rollback.
     * Alfa's before-save is asked before the lock and the transaction.
     *
     * STOCK. The row never carries stock, nor an existing product's tracking
     * setting: every stock, tracking and combination refusal that can be known is
     * returned, in the model error, before the row is written; a change of the
     * tracking setting is written by the inventory service right after the row
     * save, with the opening stock of a switch to tracked; changed stock figures
     * of a product that tracks stock are applied through the inventory service,
     * all locations or none, after the combinations are saved.
     *
     * ARCHIVE. The row never carries a state that moves the product into the
     * archive: an existing product keeps its stored state and a new one is written
     * unpublished. A product that still holds stock or claims, or whose figures
     * disagree with its stock records, is refused before the row is written, as
     * the list's Archive is. Otherwise publish() makes the move after everything
     * else, projections included, so the inventory service judges it under its own
     * locks with what this save changed; a refusal there leaves the product where
     * it was while the rest of the save stands, and the save's warnings say why
     * (an error, as the screen's messages and the REST API's meta.warnings read
     * it). A save that posts any other state for an archived product is refused
     * whole: an archived product returns to the active catalogue only through
     * restoreArchived(). The row write itself never crosses the archive either
     * way (ItemTable::store()), so an archive or a restore that commits while the
     * save runs stands.
     *
     * QUANTITY RULES. The minimum, step and maximum are exact decimals. A posted
     * rule is parsed exactly and normalised (an empty or zero minimum is 1, an
     * empty step is 1, an empty or zero maximum is no limit); a rule that is not a
     * number within the quantity precision, a negative rule, a step of zero, a
     * minimum above the maximum, and a set of rules that leaves no whole quantity
     * to sell are refused before anything is written. Only a set this save changes
     * is judged, together with every current combination that inherits a changed
     * rule. A change of the quantity rules, the backorder action or the safety
     * stock of an existing product is recorded by the inventory service, so every
     * cached stock verdict is rebuilt.
     *
     * @internal ItemWriteService::save() runs it: an extension saves a product through the service.
     *
     * @param ItemWriteService $write The write: the data, the form as posted, the uploaded files, a copy's original.
     *
     * @return bool True on success, False on error.
     *
     * @since  3.0.0
     */
    public function write(ItemWriteService $write): bool
    {
        $data = $write->data();
        $table = $this->getTable();

        // Recover the per-language flat keys (e.g. name_en_gb) and other undeclared
        // keys the form filter drops, without overwriting any validated field or
        // resurrecting the housekeeping fields the form unsets. Recovered
        // per-language values are safehtml-cleaned like their base field.
        $rawData = $write->form();
        $form = $this->getForm(data: $data, loadData: false) ?: null;
        $data = MultilingualHelper::mergeValidatedFormData(validated: $data, raw: $rawData, form: $form);

        $pk = (int) ($data['id'] ?? (int) $this->getState($this->getName() . '.id'));

        // The SKUs the product and its combinations hold before the save: one they keep is never refused for it.
        $skusBefore = SkuIndex::skusOf(itemId: $pk);

        // STOCK INTENT. The stock field never writes a column: a posted figure is an
        // instruction to the inventory service, applied after the row save. A shop
        // stocking one location posts the plain 'stock' figure, otherwise the
        // per-location breakdown. An empty figure is no figure, and a negative one
        // is taken as typed.
        $stockProvided = \array_key_exists('stock', $data);
        $stockRaw = $stockProvided && \is_scalar($data['stock']) ? trim((string) $data['stock']) : '';
        $stockRequested = $stockRaw !== '' && is_numeric($stockRaw) ? (float) $stockRaw : null;
        $locationStock = null;

        if (isset($rawData['inventory_stock']) && \is_array($rawData['inventory_stock'])) {
            $locationStock = $rawData['inventory_stock'];
        }

        // THE FIGURE THE OPERATOR ACTUALLY SAW, carried back by the field, keyed by
        // location id with 0 for the single-figure rendering. A figure is a command
        // only when it differs from what was rendered, so a form left open while
        // stock sells cannot put the sold units back. A programmatic save (API, CLI)
        // renders nothing; its figures are compared with the stored figures instead.
        $stockBaseline = null;

        if (isset($rawData['inventory_stock_baseline']) && \is_array($rawData['inventory_stock_baseline'])) {
            $stockBaseline = $rawData['inventory_stock_baseline'];
        }

        unset(
            $data['stock'],
            $data['available_quantity'],
            $data['inventory_stock'],
            $data['inventory_stock_baseline'],
        );

        // Inventory POLICY columns (config, not quantities), written explicitly
        // after the save. The backorder action is stored in the one normalised
        // form every reader resolves: an action, '' to follow the shop, or NULL for
        // anything else. An empty safety stock persists as NULL (the global default).
        $policyValues = null;

        if (\array_key_exists('backorder', $data) || \array_key_exists('min_qty', $data)) {
            $policyValues = [
                'backorder' => BackorderPolicy::normaliseStoredValue(value: $data['backorder'] ?? ''),
                'min_qty' => trim((string) ($data['min_qty'] ?? '')) === '' ? null : (float) $data['min_qty'],
            ];
        }

        unset($data['backorder'], $data['min_qty']);

        // The form refuses a negative dimension or weight; data that comes past it is stored as 0. One the save leaves
        // out (a REST write that does not send it) is not touched: a new item takes the column's default, an existing one keeps what it has.
        foreach (['width', 'height', 'depth', 'weight'] as $measure) {
            if (isset($data[$measure]) && $data[$measure] < 0) {
                $data[$measure] = 0;
            }
        }

        $data['meta_data'] = json_encode(
            ['robots' => $data['robots'] ?? ''],
        );

        $newDropped = $write->uploads();

        // A NEW category of the product, or a new default category, must be available (not archived or trashed,
        // not inside an archived or trashed category); a category the product already holds is kept.
        $db = $this->alfaDriver();
        $storedDefault = $pk > 0
            ? (int) $db->setQuery(
                'SELECT ' . $db->quoteName('id_category_default') . ' FROM ' . $db->quoteName('#__alfa_items')
                . ' WHERE ' . $db->quoteName('id') . ' = ' . $pk,
            )->loadResult()
            : 0;
        $categoryRefusal = RecordPickerPolicy::categoryRefusalForSave(
            recordId:     $pk,
            posted:       array_merge((array) ($data['categories'] ?? []), [(int) ($data['id_category_default'] ?? 0)]),
            table:        '#__alfa_items_categories',
            recordColumn: 'item_id',
            alsoHeld:     [$storedDefault],
        );

        if ($categoryRefusal !== null) {
            return $this->refuseSave(messages: [$categoryRefusal], pointer: '/categories');
        }

        // A NEW manufacturer of the product must be one its picker offers (RecordPickerPolicy): never one archived or
        // in the trash; one the product holds is kept whatever its state.
        $manufacturerRefusal = \array_key_exists('manufacturers', $data) ? self::newChoiceRefusal(
            label: 'COM_ALFA_FORM_LBL_MANUFACTURERS',
            table: '#__alfa_manufacturers',
            langPk: 'id_manufacturer',
            posted: (array) $data['manufacturers'],
            stored: $pk > 0 ? (array) AlfaHelper::getAssocsFromDb($pk, '#__alfa_items_manufacturers', 'item_id', 'manufacturer_id') : [],
        ) : null;

        if ($manufacturerRefusal !== null) {
            return $this->refuseSave(messages: [$manufacturerRefusal], pointer: '/manufacturers');
        }

        // A row of the Sections tab may newly replace only a page section its Replaces picker offers: not one archived
        // or in the trash, nor one whose categories do not reach the categories the product has after this save, where
        // the row would not show. A section a stored row replaces is kept.
        $sectionsRefused = ItemSections::refusedNewReplacing(
            db: $db,
            posted: $data['sections'] ?? [],
            stored: ItemSections::rows(db: $db, itemId: $pk),
            categoryIds: array_map('intval', [
                (int) ($data['id_category_default'] ?? $storedDefault),
                ...(\array_key_exists('categories', $data) ? (array) $data['categories'] : (array) ($pk > 0 ? AlfaHelper::getAssocsFromDb($pk, '#__alfa_items_categories', 'item_id', 'category_id') : [])),
            ]),
        );

        if ($sectionsRefused !== []) {
            return $this->refuseSave(messages: [RecordPickerPolicy::refusalOf(
                field: Text::_('COM_ALFA_FORM_LBL_ITEM_SECTIONS'),
                refused: $sectionsRefused,
                names: PageSectionRecords::pickerNames(db: $db, ids: array_keys($sectionsRefused)),
            )], pointer: '/sections');
        }

        // RELATED PRODUCTS, judged before the transaction: a link the product cannot take (itself, a product named
        // twice or one that does not exist, a combination or a value that is not the linked product's) is refused and
        // nothing is saved. A copy has no id yet, so none of its rows can name it. A form with no row carries no list,
        // which empties the links as it empties the other lists.
        $relatedLinks = RelatedItems::posted(posted: $data['related'] ?? []);
        $relatedRefusals = RelatedItems::refusals(db: $db, itemId: $pk, links: $relatedLinks);

        if ($relatedRefusals !== []) {
            $this->setError(new RelatedLinksRefusedException(refusals: $relatedRefusals));

            return false;
        }

        // THE SHIPPING AND PAYMENT LISTS, judged before the transaction (ItemMethods): "only these" with no method
        // chosen is refused, never stored as every method, and so is a method the form does not offer.
        foreach (MethodKind::cases() as $kind) {
            $methodsRefusal = \array_key_exists($kind->scopeName(), $data)
                ? ItemMethods::choiceRefusal(
                    db: $this->alfaDriver(),
                    kind: $kind,
                    choice: (string) $data[$kind->scopeName()],
                    ids: $data[$kind->listName()] ?? [],
                    held: $pk > 0 ? (ItemMethods::forItems($this->alfaDriver(), $kind, [$pk])[$pk]->item ?? []) : [],
                )
                : null;

            if ($methodsRefusal !== null) {
                $this->setError($methodsRefusal);

                return false;
            }
        }

        // THE LABELS, judged before the transaction (ItemLabels): the labels the product ticks with their corners and
        // places of the product page, and its own labels with the New label's corner, which travel with the row as its
        // label_settings column (the New label's choice is a column of the row, new_label); an own label whose period
        // ends before it starts is refused and nothing is saved. A write that posts no ticks leaves them as they are;
        // one that posts none of the settings' fields leaves the column as it is.
        $labelRows = \array_key_exists('labels', $data) ? ItemLabels::posted(labels: $data['labels']) : null;
        $labelsHidden = \array_key_exists('labels', $data) ? ItemLabels::hiddenPosted(labels: $data['labels']) : null;
        $labelSettingsKeys = ['new_label_corner', 'own_labels'];

        // A label newly ticked must be one the Labels tab offers (RecordPickerPolicy): never one archived or in the
        // trash. One the product ticks is kept, whatever its state, until it is unticked.
        $labelRefusal = $labelRows !== null ? self::newChoiceRefusal(
            label: 'COM_ALFA_FORM_LBL_ITEM_LABELS',
            table: '#__alfa_labels',
            langPk: 'id_label',
            posted: array_keys($labelRows),
            stored: $pk > 0 ? array_keys(ItemLabels::forItems(db: $this->alfaDriver(), itemIds: [$pk])[$pk] ?? []) : [],
        ) : null;

        if ($labelRefusal !== null) {
            return $this->refuseSave(messages: [$labelRefusal], pointer: '/labels');
        }

        if (array_intersect_key($data, array_flip($labelSettingsKeys)) !== []) {
            // A write that posts some of the fields (a REST PATCH, a New label corner not offered) keeps the stored
            // values of the others.
            $stored = ItemLabels::settingsOf($pk > 0 && array_diff($labelSettingsKeys, array_keys($data)) !== [] ? ($this->getItem($pk)->label_settings ?? null) : null);
            $data[ItemLabels::SETTINGS_COLUMN] = ItemLabels::settingsPosted(
                newCorner: \array_key_exists('new_label_corner', $data) ? $data['new_label_corner'] : $stored['new']['corner'],
                own:       \array_key_exists('own_labels', $data) ? $data['own_labels'] : $stored['own'],
            );
            $labelRefusals = ItemLabels::refusals(settings: $data[ItemLabels::SETTINGS_COLUMN]);

            if ($labelRefusals !== []) {
                return $this->refuseSave(messages: $labelRefusals, pointer: '/own_labels');
            }
        }

        unset($data['new_label_corner'], $data['own_labels']);

        // A thumbnail the gallery names must be an image file of the media folders (MediaHelper::thumbnailRefusals()):
        // a save naming any other is refused before anything is written, from the form and the API alike, so the
        // gallery keeps the thumbnails it stores.
        $thumbnailRefusals = MediaHelper::thumbnailRefusals(mediaData: (array) ($data['media'] ?? []));

        if ($thumbnailRefusals !== []) {
            return $this->refuseSave(messages: $thumbnailRefusals, pointer: '/media');
        }

        // PRE-FLIGHT: every stock, tracking and combination refusal that can be
        // known before the row is written refuses the whole save up front, so a
        // refused request writes nothing at all.
        $stockPlan = $this->stockSavePlan(
            pk:             $pk,
            data:           $data,
            stockProvided:  $stockProvided,
            stockRaw:       $stockRaw,
            stockRequested: $stockRequested,
            locationStock:  $locationStock,
            stockBaseline:  $stockBaseline,
        );

        // The stock figures the write sends, else its switch of tracking, which the plan refused.
        if ($stockPlan['refusals'] !== []) {
            return $this->refuseSave(messages: $stockPlan['refusals'], pointer: $stockProvided ? '/stock' : ($locationStock !== null ? '/inventory_stock' : '/manage_stock'));
        }

        // A price row of a deleted place is never widened to every place.
        if ($pk > 0 && \is_array($data['prices'] ?? null)) {
            $widened = PriceRowPlaces::widenedFromDeleted(itemId: $pk, combinationId: null, rows: $data['prices']);

            if ($widened !== []) {
                return $this->refuseSave(messages: [PriceRowPlaces::refusal(widened: $widened)], pointer: '/prices');
            }
        }

        // A price is stored exactly as typed: a row whose figure is not a number, or has more decimals or digits
        // than the column holds, is refused here, naming the row, before anything is written.
        $priceRefusals = self::priceRefusals(rows: \is_array($data['prices'] ?? null) ? $data['prices'] : []);

        if ($priceRefusals !== []) {
            return $this->refuseSave(messages: $priceRefusals, pointer: '/prices');
        }

        // The variants' price cells a screen posts with the product's prices, and nothing else of the variants (the
        // items list's price window): judged by the grid's own rule before anything is written.
        $priceCells = $pk > 0 ? ItemFieldsAdminHelper::priceCells(payload: \is_array($data['combination_price_cells'] ?? null) ? $data['combination_price_cells'] : []) : [];

        if ($priceCells !== []) {
            // Judged against the product's prices as this save leaves them.
            $cellRefusals = ItemFieldsAdminHelper::combinationSaveRefusals(itemId: $pk, payload: $priceCells, deletedCombinationIds: '', productRows: \is_array($data['prices'] ?? null) ? $data['prices'] : null);

            if ($cellRefusals !== []) {
                return $this->refuseSave(messages: array_values($cellRefusals), pointer: '/combination_price_cells');
            }
        }

        // The variants' stock cells a screen posts alone (the items list's stock window): judged by the grid's own rule
        // before anything is written.
        $stockCells = $pk > 0 ? ItemFieldsAdminHelper::stockCells(payload: \is_array($data['combination_stock_cells'] ?? null) ? $data['combination_stock_cells'] : []) : [];

        if ($stockCells !== []) {
            $cellRefusals = ItemFieldsAdminHelper::combinationSaveRefusals(itemId: $pk, payload: $stockCells, deletedCombinationIds: '');

            if ($cellRefusals !== []) {
                return $this->refuseSave(messages: array_values($cellRefusals), pointer: '/combination_stock_cells');
            }
        }

        // The variants' stock by location a screen posts alone on a shop with several locations (the stock window): judged
        // by the variant's Edit window's own rule before anything is written.
        $locationCells = $pk > 0 ? ItemFieldsAdminHelper::locationStockCells(payload: \is_array($data['combination_location_stock'] ?? null) ? $data['combination_location_stock'] : []) : [];

        if ($locationCells !== []) {
            $cellRefusals = ItemFieldsAdminHelper::locationStockRefusals(itemId: $pk, cells: $locationCells);

            if ($cellRefusals !== []) {
                return $this->refuseSave(messages: $cellRefusals, pointer: '/combination_location_stock');
            }
        }

        // The variants' SKU boxes a screen posts beside their prices or stock (the items list's windows): only the SKUs
        // changed on the page, a malformed one refused here before anything is written. A SKU another product or variant
        // holds is refused by the registry at the end of the save, as the variants grid's is.
        $skuCells = $pk > 0 ? ItemFieldsAdminHelper::changedSkus(
            itemId: $pk,
            cells: ItemFieldsAdminHelper::skuCells(payload: \is_array($data['combination_sku_cells'] ?? null) ? $data['combination_sku_cells'] : []),
        ) : [];

        if ($skuCells !== []) {
            $cellRefusals = ItemFieldsAdminHelper::skuRefusals(itemId: $pk, skus: $skuCells, markup: true);

            if ($cellRefusals !== []) {
                return $this->refuseSave(messages: $cellRefusals, pointer: '/combination_sku_cells');
            }
        }

        // The posted quantity rules, parsed exactly and normalised in $data.
        $ruleAt = null;
        $ruleRefusals = $this->quantityRuleRefusals(pk: $pk, data: $data, form: $form, at: $ruleAt);

        if ($ruleRefusals !== []) {
            return $this->refuseSave(messages: $ruleRefusals, pointer: $ruleAt ?? '/quantity_min');
        }

        // A move into the archive is made by publish() at the end of the save, never
        // by the row write; an archive the stock refuses is refused here. An
        // archived product leaves the archive only through restoreArchived().
        $archiveMove = $this->postedArchiveMove(pk: $pk, data: $data);

        if ($archiveMove !== null && $archiveMove !== CombinationState::ARCHIVED) {
            return $this->refuseSave(messages: [Text::sprintf('COM_ALFA_ITEM_ARCHIVED_RESTORE_FIRST', $pk)], pointer: '/state');
        }

        if ($archiveMove === CombinationState::ARCHIVED && $pk > 0) {
            $blockers = (new InventoryService())->retirementBlockers(itemId: $pk, combinationIds: null);

            if ($blockers !== []) {
                return $this->refuseSave(messages: [$this->stockHeldMessage(
                    key:      'COM_ALFA_ITEM_ARCHIVE_STOCK_HELD',
                    itemId:   $pk,
                    blockers: $blockers,
                )], pointer: '/state');
            }

            if (!$this->projectionsAgree(itemId: $pk)) {
                return $this->refuseSave(messages: [Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE')], pointer: '/state');
            }
        }

        if ($archiveMove !== null) {
            if ($pk > 0) {
                unset($data['state']);
            } else {
                $data['state'] = CombinationState::UNPUBLISHED;
            }
        }

        // A change of the tracking setting is written by the inventory service after
        // the row save, with the opening stock of a switch to tracked and the
        // operation that records it (the row write never carries the setting of an
        // existing product: ItemTable::store holds it back).
        if ($stockPlan['flagChange']) {
            unset($data['manage_stock']);
        }

        // The sale rules as stored before the save, to tell whether it changed them.
        $saleRulesBefore = $pk > 0 ? $this->saleRuleFacts(itemId: $pk) : null;

        // URL ALIASES, judged before anything is written: a save that would put this product
        // on another one's address in any language is refused; an address it already shared
        // is kept and said after the save. A copy takes its own aliases, generated.
        if ($write->isCopy()) {
            // A SKU names one product: a copy of a product keeps none of the SKU its original holds, and says so. The
            // registry names the unit that holds it; a SKU the registry never took (a duplicate kept from before it) is
            // the original's own when the copy still carries it, compared as the registry compares (letter case aside).
            $copiedSku = trim((string) ($data['sku'] ?? ''));
            $skuHolder = $copiedSku === '' ? null : SkuIndex::holder(sku: $copiedSku);

            if ($skuHolder === null && $copiedSku !== '') {
                $originalSku = trim((string) $db->setQuery(
                    $db->getQuery(true)
                        ->select($db->quoteName('sku'))
                        ->from($db->quoteName('#__alfa_items'))
                        ->where($db->quoteName('id') . ' = ' . $write->copyOf()),
                )->loadResult());
                $skuHolder = mb_strtolower($originalSku) === mb_strtolower($copiedSku) ? new SkuUnit(itemId: $write->copyOf(), combinationId: 0) : null;
            }

            if ($skuHolder !== null) {
                $data['sku'] = '';
                $write->warn(msg: Text::sprintf(
                    'COM_ALFA_SKU_COPY_LEFT_EMPTY',
                    SkuIndex::shown(sku: $copiedSku),
                    InventoryUnitException::labelFor(itemId: $skuHolder->itemId, combinationId: $skuHolder->combinationId),
                ));
            }

            $data = MultilingualHelper::releaseCopiedAliases(
                data:              $data,
                tableName:         '#__alfa_items',
                primaryColumnName: 'id_item',
                originalId:        $write->copyOf(),
                aliasFields:       MultilingualAliasConfig::FIELDS['#__alfa_items'],
            );
        }

        $aliasClashes = MultilingualHelper::aliasClashes(
            tableName:         '#__alfa_items',
            primaryColumnName: 'id_item',
            currentId:         $pk,
            data:              $data,
            aliasFields:       MultilingualAliasConfig::FIELDS['#__alfa_items'],
        );

        if ($aliasClashes['refuse'] !== []) {
            return $this->refuseSave(messages: $aliasClashes['refuse'], pointer: $aliasClashes['at']);
        }

        // A new item's rebuild mark travels in its insert (an existing item's is written right before the save).
        if ($pk <= 0) {
            $data['projection_dirty_at'] = ProjectionManager::markNow();
        }

        // Alfa's before-save is asked before the item's lock and transaction, so its listeners run
        // under neither. Plugin code still runs inside the transaction: Joomla's onContentBeforeSave (in
        // AdminModel::save()), Joomla's Table events and the media plugins' events of the image writes
        // (onAlfaMediaValidate, onAlfaMediaBeforeProcess, onAlfaMediaAfterProcess). What such a listener writes on this
        // connection is rolled back with a save that fails, and the listener is not told; what it writes elsewhere (a
        // file, another service) stays. The language tables the save writes are made before the transaction too: DDL
        // commits implicitly.
        $asked = $this->alfaAskSave(data: $data);

        if ($asked === null) {
            return false;
        }

        // The language tables are made before the transaction opens, the item's and its variants' (the grid's edits run
        // inside it): DDL commits implicitly.
        MultilingualHelper::ensureLangSchemaForData(tableName: '#__alfa_items', primaryColumnName: 'id_item', data: $data);
        ItemFieldsAdminHelper::ensureCombinationLangSchema();
        ItemSections::ensureSchema();

        // The rebuild this save owes is recorded before its first write: an existing item's mark in a
        // statement of its own right before the transaction, a new item's in its insert. The item's lock is taken right
        // before the mark and held through the save's commit and the rebuild of step 4, so no other rebuild clears the
        // mark while this save is still to commit. A save that dies leaves the mark, which a tick turns into the
        // catalogue job. A lock not granted within its wait never fails the save: the mark and the row are written, and
        // step 4 leaves the rebuild to the catalogue job (the lock logged why).
        $itemLock = new IndexRebuildLock();
        $locked = $pk > 0 ? array_keys($itemLock->acquire(itemIds: [$pk]), IndexRebuildLock::GRANTED, true) : [];

        // ONE TRANSACTION for the whole save: the row, its translations, media, prices, categories,
        // manufacturers, audiences, options, downloads, combinations, stock and archive move are committed together,
        // or none of them is. What follows a save (the catalogue rebuild, the category caches, the visibility event,
        // onItemAfterSave, and Joomla's and Alfa's after-save events) runs at its commit and never after a rollback.
        // Inside a caller's transaction the commit is the caller's: the rebuild is then owed to the catalogue job,
        // since it would run after this save's lock is released.
        $nested = TransactionState::isOpen(db: $db);
        $level = TransactionState::level(db: $db) + 1;
        // A step that reports its own refusal and carries on must not carry on once its failure ended this save's
        // transaction (a deadlock ends every level): the save is then rolled back as a whole.
        $levelLost = static fn (): bool => TransactionState::level(db: $db) < $level;

        try {
            if ($pk > 0) {
                ProjectionManager::mark(itemIds: [$pk]);
                // Its search words are owed with the save: a search reads it live until the rebuild of step 4 writes
                // them (a new item has none yet).
                WordIndex::owe(itemIds: [$pk]);
            }

            $db->transactionStart(true);

            $this->alfaSaveAsked = $asked;

            if (!parent::save($data)) {
                TransactionState::rollBackLevel(db: $db);

                return false;
            }

            $currentId = $pk > 0 ? $pk : (int) $this->getState($this->getName() . '.id'); //get the id from joomla state

            if ($pk <= 0 && $currentId > 0) {
                // The new row carries its mark; it is written again under the lock, so a rebuild that took the new
                // item before this save did leaves the save's later writes marked.
                $locked = array_keys($itemLock->acquire(itemIds: [$currentId]), IndexRebuildLock::GRANTED, true);
                ProjectionManager::mark(itemIds: [$currentId]);
            }

            if ($stockPlan['flagChange']) {
                $trackingChange = null;
                $trackingError = null;

                try {
                    $trackingChange = (new InventoryService())->changeTracking(
                        itemId:         $currentId,
                        combinationId:  null,
                        value:          $stockPlan['flag'],
                        openingTargets: $stockPlan['transition'] === 'on' ? $stockPlan['openings'] : null,
                        context:        InventoryContext::ambient(),
                    );
                } catch (Throwable $refusal) {
                    if ($levelLost()) {
                        throw $refusal;
                    }

                    $trackingError = $refusal;
                }

                $this->reportTrackingChange(itemId: $currentId, result: $trackingChange, error: $trackingError, write: $write);
            }

            // MULTILINGUAL: persist per-language translations (name, alias, short_desc,
            // full_desc, meta_title, meta_desc). A blank alias slug is generated,
            // sanitised and made globally unique (an item can belong to many categories).
            MultilingualHelper::saveMultilingualData(
                currentId:         $currentId,
                primaryColumnName: 'id_item',
                tableName:         '#__alfa_items',
                data:              $data,
                aliasFields:       MultilingualAliasConfig::FIELDS['#__alfa_items'],
            );

            foreach ($aliasClashes['warn'] as $warning) {
                $write->warn($warning, 'warning');
            }

            if (!empty($data['media'])) {
                $defaultLangTag = MultilingualHelper::getDefaultLanguageTag();

                MediaHelper::saveMedia(
                    mediaData:      $data['media'],
                    droppedMedia:   $newDropped,
                    itemId:         $currentId,
                    mediaOrigin:    $this->name,
                    customFileName: $data['alias_' . $defaultLangTag] ?? '',
                    copiedFrom:     $write->isCopy() ? $write->copyOf() : 0,
                );
            }

            $currentId = $pk > 0 ? $pk : (int) $this->getState($this->getName() . '.id'); //get the id from joomla state

            // AUTO SET DEFAULT CATEGORY ID AND CATEGORIES ARRAY
            // Check if $categoryIdDefault is set, if not set it to the first category
            $categoryIdDefault = $data['id_category_default'];
            $categories = $data['categories'] ?? [];

            if (!isset($categoryIdDefault) && !empty($categories)) {
                $categoryIdDefault = $categories[0]; // assuming categories are indexed as an array
            }

            // Check if $defaultCategoryId exists in $data['categories'], if not, add it
            if (!in_array($categoryIdDefault, $categories)) {
                $data['categories'][] = $categoryIdDefault;
            }
            // END OF AUTO SET DEFAULT CATEGORY ID AND CATEGORIES ARRAY

            // Step 2: save prices
            // ?? null, not ?? []: absent must stay a no-op (setPrices bails on a
            // non-array), because [] means "delete every price row". Without the
            // coalesce a body that omits prices raised an undefined-key warning
            // straight into the API's JSON response.
            // Prices changed since the writer read them are refused, under a lock on them until the commit.
            if ($this->expectedPricesState !== null && $pk > 0) {
                PricesState::assertUnchanged(db: $db, itemId: $pk, expected: $this->expectedPricesState);
            }

            // Stock that moved since the writer read it is refused, under a lock on its records until the commit.
            if ($this->expectedStockState !== null && $pk > 0) {
                StockState::assertUnchanged(db: $db, itemId: $pk, expected: $this->expectedStockState);
            }

            $this->setPrices($currentId, $data['prices'] ?? null);

            if (\is_array($data['prices'] ?? null)) {
                // The price check's stored result is out of date from this change: one write, no check here.
                PriceAuditStore::markStale(db: $db);
            }

            // What the product sells for or has to sell may have changed with this save (its prices, its own fields,
            // its combinations): recorded in the save's transaction, for the REST API's filter[changed_since].
            CommerceChange::mark(db: $db, itemIds: [$currentId]);

            // Step 3: save all associations
            // Get old categories BEFORE overwriting so we can clear their cache too
            $oldCategories = AlfaHelper::getAssocsFromDb($currentId, '#__alfa_items_categories', 'item_id', 'category_id');
            $newCategories = $data['categories'] ?? [];

            AlfaHelper::setAssocsToDb($currentId, $newCategories, '#__alfa_items_categories', 'item_id', 'category_id');
            AlfaHelper::setAssocsToDb($currentId, $data['manufacturers'] ?? [], '#__alfa_items_manufacturers', 'item_id', 'manufacturer_id');

            // The categories whose cache the commit clears (old + new).
            $affectedCategories = array_unique(array_merge(
                array_map('intval', $oldCategories),
                array_map('intval', $newCategories),
            ));

            AlfaHelper::setAssocsToDb($currentId, $data['allowedUsers'] ?? [], '#__alfa_items_users', 'item_id', 'user_id');
            AlfaHelper::setAssocsToDb($currentId, $data['allowedUserGroups'] ?? [], '#__alfa_items_usergroups', 'item_id', 'usergroup_id');

            // The shipping and payment methods the product is shipped and paid with: every method (no row) or the
            // chosen ones. A write that does not post a kind's choice leaves its list as it is.
            foreach (MethodKind::cases() as $kind) {
                if (\array_key_exists($kind->scopeName(), $data)) {
                    ItemMethods::replace(
                        db:            $db,
                        kind:          $kind,
                        itemId:        (int) $currentId,
                        combinationId: 0,
                        methodIds:     ItemMethods::posted(kind: $kind, choice: (string) $data[$kind->scopeName()], ids: $data[$kind->listName()] ?? [], combination: false),
                    );
                }
            }

            // The related products, in the posted order: each written only while its product (and its combination)
            // exists, so one deleted since the check above leaves no link.
            RelatedItems::replace(db: $db, itemId: (int) $currentId, links: $relatedLinks);

            // The labels, as the Labels tab posted them: those given one by one and those it turns off.
            if ($labelRows !== null) {
                ItemLabels::replace(db: $db, itemId: (int) $currentId, rows: $labelRows, hidden: $labelsHidden);
            }

            // The product's own page sections, as the Sections tab posted them: a form with no row carries no list,
            // which empties them as it empties the other lists; a REST PATCH and a change built in code that leave the
            // key out keep the stored rows (ItemWriteService::KEPT_WHEN_ABSENT lays them back, as the related products).
            ItemSections::replace(db: $db, itemId: (int) $currentId, rows: ItemSections::posted($data['sections'] ?? []));

            // ITEM FIELDS: options and specifications are ADDED by their pickers (item.addOptions, item.addInfoValues),
            // combinations by the generator. The item save writes the LIST edits through the one way they are written
            // (ItemOptionService): the options' price changes, order and removals, and the specifications' removals
            // and order. A refused option list leaves both lists as they were and says why; the rest of the save stands.
            $this->saveOptionLists(itemId: (int) $currentId, data: $data, write: $write);
            // Per-item GROUP order: the option/info field groups, dragged by header.
            ItemFieldsAdminHelper::saveItemFieldOrder(
                itemId:          $currentId,
                orderedFieldIds: (array) ($data['field_order'] ?? []),
            );
            // Per-item REQUIRED overrides ('' = inherit the field's global flag).
            ItemFieldsAdminHelper::saveItemFieldRequired(
                itemId:  $currentId,
                payload: (array) ($data['field_required'] ?? []),
            );

            // DOWNLOADS: persist the Downloads-tab metadata grid (title, limits,
            // variant binding, state); file bytes stay on the AJAX tasks
            // (upload/replace/delete need multipart + immediate GC).
            Entitlements::saveItemDownloadsMeta(
                itemId:  $currentId,
                payload: (array) ($data['item_downloads'] ?? []),
            );

            // Field plugin config is NOT saved here: it is written through the
            // field's row actions (the configure popup -> FieldParams), so the
            // item save stays out of plugin-owned config entirely.

            // COMBINATIONS: persist the grid edits first (they reference rows from
            // before this save). Combinations are NOT auto-generated here; the
            // admin generates them explicitly from the grid's Generate panel
            // (additive by design), so no orphan handling is needed.
            // A refusal here means the stock or a variant's price rows changed after
            // the pre-flight: the grid edits roll back as a whole while the product
            // row stands, so the save reports it as its own error and carries on.
            // Every refusal the grid throws is a complete sentence, so it follows the
            // saved notice whole.
            try {
                ItemFieldsAdminHelper::saveCombinations(
                    itemId:                 $currentId,
                    payload:                (array) ($data['combinations'] ?? []),
                    defaultId:              (string) ($data['combinations_default'] ?? ''),
                    deletedCombinationIds:  (string) ($data['deleted_combination_ids'] ?? ''),
                );

                // The variants' price cells alone, judged before the transaction.
                ItemFieldsAdminHelper::savePriceCells(itemId: $currentId, payload: $priceCells);

                // The variants' stock cells alone, judged before the transaction, through the stock ledger.
                ItemFieldsAdminHelper::saveStockCells(itemId: $currentId, payload: $stockCells);

                // The variants' stock by location alone, likewise, by the variant's Edit window's writer; a variant it
                // did not apply (it stopped keeping stock meanwhile) is said as a warning.
                foreach (ItemFieldsAdminHelper::saveLocationStockCells(itemId: $currentId, cells: $locationCells) as $notApplied) {
                    Factory::getApplication()->enqueueMessage($notApplied, 'warning');
                }

                // The variants' changed SKUs alone; the registry below judges them with the rest of the product's.
                ItemFieldsAdminHelper::writeSkus(itemId: $currentId, skus: $skuCells);
            } catch (RuntimeException $combinationError) {
                if ($levelLost()) {
                    throw $combinationError;
                }

                Log::add(
                    entry:    'Item ' . $currentId . ' saved, but its combination changes were refused: '
                              . ErrorText::of($combinationError),
                    priority: Log::ERROR,
                    category: 'com_alfa.inventory',
                );

                $write->warn(
                    msg:  Text::sprintf('COM_ALFA_ITEM_SAVED_VARIANTS_NOT_CHANGED', ErrorText::of($combinationError)),
                    type: 'error',
                );
            }

            // VARIANT IMAGES: an image dropped in a variant's Image cell of the grid travels with the product's form and
            // is stored here, with the product, as the variant's next image. A form closed without saving sent
            // nothing, so nothing of it was ever written.
            $this->saveCombinationImages(itemId: (int) $currentId, files: $write->combinationUploads(), write: $write);

            // STOCK ADAPTER (see the extraction above): converge the item-level
            // unit to the changed figures through the kernel. It runs only for a
            // product that tracks stock as STORED after the row save, never in a save
            // that switched tracking (the switch booked its own opening stock), and
            // never for a product with combinations, which has no item-level unit.
            // Archived combinations are kept only for order history, so a product
            // whose combinations are all archived is a plain product again.
            $hasCombinations = (int) $db->setQuery(
                $db->getQuery(true)
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__alfa_item_combinations'))
                    ->where($db->quoteName('item_id') . ' = ' . $currentId)
                    ->where(CombinationState::currentSql(column: $db->quoteName('state'))),
            )->loadResult() > 0;
            $storedManageStock = (int) $db->setQuery(
                $db->getQuery(true)
                    ->select('COALESCE(' . $db->quoteName('manage_stock') . ', 0)')
                    ->from($db->quoteName('#__alfa_items'))
                    ->where($db->quoteName('id') . ' = ' . $currentId),
            )->loadResult();

            if ($stockPlan['transition'] === null && !$hasCombinations && $storedManageStock === 1) {
                // A REFUSED STOCK ADJUSTMENT IS NOT A FAILED SAVE. The row and its
                // combinations are already committed, so the save is reported as the
                // success it is and the stock refusal as its own error naming the
                // reason; the operator corrects the quantity and saves again.
                try {
                    $this->applyStockAdapter(
                        itemId:         $currentId,
                        locationStock:  $locationStock,
                        stockProvided:  $stockProvided,
                        stockRequested: $stockRequested,
                        stockBaseline:  $stockPlan['baseline'],
                    );
                } catch (Throwable $stockError) {
                    if ($levelLost()) {
                        throw $stockError;
                    }

                    Log::add(
                        entry:    'Item ' . $currentId . ' saved, but its stock could not be adjusted: '
                                  . ErrorText::of($stockError),
                        priority: Log::ERROR,
                        category: 'com_alfa.inventory',
                    );

                    // Stock reserved after the pre-flight is refused by the kernel under
                    // the record's lock; the operator reads the floor it keeps. Its
                    // sentence is complete, so it follows the saved notice whole.
                    $write->warn(
                        msg:  match (true) {
                            $stockError instanceof InventoryIntegrityException => $this->inventoryRefusalMessage(error: $stockError),
                            $stockError instanceof InventoryReservedFloorException => Text::sprintf(
                                'COM_ALFA_ITEM_SAVED_STOCK_NOT_CHANGED',
                                $this->inventoryRefusalMessage(error: $stockError),
                            ),
                            default => Text::sprintf('COM_ALFA_ITEM_SAVED_STOCK_REFUSED', ErrorText::of($stockError)),
                        },
                        type: 'error',
                    );
                }
            }

            // Persist the policy overrides (NULL = global default).
            if ($policyValues !== null) {
                $db->setQuery(
                    $db->getQuery(true)
                    ->update($db->quoteName('#__alfa_items'))
                    ->set($db->quoteName('backorder') . ' = ' . ($policyValues['backorder'] === null ? 'NULL' : $db->quote($policyValues['backorder'])))
                    ->set($db->quoteName('min_qty') . ' = ' . ($policyValues['min_qty'] === null ? 'NULL' : (float) $policyValues['min_qty']))
                    ->where($db->quoteName('id') . ' = ' . $currentId),
                )->execute();
            }

            // A changed sale rule changes stock verdicts: the inventory service records
            // it, which moves the inventory version every cached verdict is keyed on.
            // The save stands whatever happens to that record.
            if ($saleRulesBefore !== null && $saleRulesBefore !== $this->saleRuleFacts(itemId: $currentId)) {
                try {
                    (new InventoryService())->recordSaleRules(itemId: $currentId, context: InventoryContext::ambient());
                } catch (Throwable $recordError) {
                    if ($levelLost()) {
                        throw $recordError;
                    }

                    Log::add(
                        entry:    'Item ' . $currentId . ' saved, but its sale rule change was not recorded: '
                                  . ErrorText::of($recordError),
                        priority: Log::ERROR,
                        category: 'com_alfa.inventory',
                    );
                }
            }

            // The move into the archive held out of the row write, made as the list
            // makes it, inside this save's transaction; publish() removes an archived
            // product from the projections. A refused move leaves the product where it
            // was while the rest of the save stands: the save's warning says why.
            $archived = false;

            if ($archiveMove !== null) {
                $moved = [$currentId];

                $archived = $this->publish(pks: $moved, value: $archiveMove, queueRefusal: false);

                if (!$archived) {
                    $write->warn(msg: (string) $this->getError(), type: 'error');
                }
            }

            // The product's SKUs and its combinations' in the registry, in this transaction: a SKU another product or
            // variant holds refuses the save, and nothing of it is kept.
            SkuIndex::keep(itemId: $currentId, before: $skusBefore);

            // What follows the save, once it has committed.
            PostCommit::defer(
                db: $db,
                label: 'the item save of #' . $currentId,
                work: function () use ($currentId, $affectedCategories, $locked, $nested, $archived, $data, $pk): void {
                    foreach ($affectedCategories as $catId) {
                        if ($catId > 0) {
                            CategoryHelper::clearCache($catId);
                        }
                    }

                    // Anyone holding a materialised copy of catalogue visibility needs to know.
                    VisibilityNotifier::changed(itemIds: [$currentId]);

                    // Step 4: rebuild every catalog projection (price, item-field values, ...)
                    // for this item. MUST be the last step: projections read the prices and
                    // associations committed above. The manager isolates and logs each
                    // projection's failures, so a sync problem never blocks the save. Without
                    // the item's lock the rebuild is owed to the catalogue job instead. A
                    // product the archive move took out of the catalogue is not rebuilt: its
                    // rows went with that move, in the same transaction.
                    if (!$archived) {
                        if ($locked !== [] && !$nested) {
                            (new ProjectionManager())->syncItem($currentId);
                        } else {
                            ProjectionManager::owe(itemIds: [$currentId]);
                        }
                    }

                    // Feature plugins persist their injected-field data into their OWN
                    // tables here (subscription settings, bundle contents, ...). Read-only
                    // payload; a listener failure never blocks the item save.
                    try {
                        $event = new ItemAfterSaveEvent('onItemAfterSave', [
                            'itemId' => $currentId,
                            'data' => $data,
                            'isNew' => $pk <= 0,
                        ]);

                        // An after phase (broadcast, isolated).
                        $plugins = AlfaPluginHelper::get();
                        $plugins->importGroup('alfa');
                        $plugins->dispatchIsolated($event);
                    } catch (Throwable $e) {
                        Log::add(
                            entry:    'onItemAfterSave listener failed for item ' . $currentId . ': '
                                      . ErrorText::of($e) . "\n" . $e->getTraceAsString(),
                            priority: Log::ERROR,
                            category: 'com_alfa',
                        );
                    }
                },
            );

            TransactionState::commitLevel(db: $db);

            return true;
        } catch (Throwable $e) {
            // Nothing of the save is kept: its writes and what it deferred go with its transaction. The mark of an
            // existing item, written before it, stays and is cleared by the next rebuild.
            TransactionState::rollBackLevel(db: $db, failure: $e);

            // A SKU in use is the merchant's to change: the refusal is said as it is, never as a failed save.
            if ($e instanceof SkuInUseException) {
                $this->setError($e);

                return false;
            }

            // Prices or stock changed since they were read: the writer is told so, by the refusal itself.
            if ($e instanceof PricesStateChanged || $e instanceof StockStateChanged) {
                throw $e;
            }

            // Another write held the same rows (two creates of one SKU at once): nothing was kept, and the same save
            // sent again finds them free, so the caller is told to send it again rather than that the save failed.
            if (MysqlError::busy(error: $e)) {
                $this->setError(new ItemSaveBusyException(
                    refusal: new Refusal(code: 'busy', sentence: Text::_('COM_ALFA_ITEM_SAVE_BUSY'), status: Refusal::CONFLICT),
                    previous: $e,
                ));

                return false;
            }

            Log::add(
                entry:    'Item ' . ($pk > 0 ? '#' . $pk : '(new)') . ' was not saved; its save was rolled back: ' . ErrorText::of($e),
                priority: Log::ERROR,
                category: 'com_alfa',
            );

            return $this->refuseSave(messages: [Text::_('COM_ALFA_ITEM_SAVE_ROLLED_BACK')]);
        } finally {
            $itemLock->release(itemIds: $locked);
        }
    }

    /**
     * Method to change the published state of one or more items.
     *
     * Extends the parent publish() to keep the price index in sync:
     *
     *   state = 1 (publish)                          -> syncItems()
     *   state = 0 / -2 / 2 (unpublish/trash/archive) -> deleteForItems()
     *
     * The target state is the same for the whole selection, so the batch goes one
     * way or the other in a single fan-out, never one projection call per key.
     *
     * Non-fatal: sync failures are logged but never block the publish operation.
     *
     * THE BATCH RULE. The products the write changes (those not in the target state yet) are marked owed
     * their rebuild by one statement (per 1,000 ids) in the state write's transaction, then rebuilt or removed a chunk of 100 at a time under the items' locks, each mark cleared
     * by compare-and-set: a request that stops after the commit leaves every item not yet rebuilt marked for the
     * catalogue job. A batch takes no lock before its mark: it cannot hold a thousand locks.
     *
     * ARCHIVING IS AN INVENTORY TRANSITION. An archived product has left current
     * commerce, and every stock identity of it is kept only for its order
     * history. Every product this call moves into the archive (value 2) goes
     * through the inventory service, which locks its stock, refuses to archive a
     * product still holding stock or claims or whose figures disagree with its
     * stock records, runs the state write below inside its transaction and records
     * one 'archive' operation per product. The state write of the whole selection
     * runs there, and a product it leaves out (checked out by another user, or
     * refused by a plugin) rolls the change back. An archived product leaves every
     * live cart in the same transaction, as an archived combination does. The
     * projection and category cache work runs after the inventory service has
     * committed.
     *
     * PUBLISHING NEVER BRINGS A PRODUCT OUT OF THE ARCHIVE. Publishing,
     * unpublishing and trashing only change the visibility of a current product.
     * A request for any of them that names an archived product is refused whole,
     * naming the archived products, and nothing changes: an archived product
     * returns to the active catalogue only through restoreArchived().
     *
     * Which products cross the archive is read under a lock on their rows that
     * the state write holds too, so a concurrent move into or out of the archive
     * never reaches a state write the inventory service did not judge.
     *
     * @param array $pks An array of item primary keys.
     * @param int $value The target state: 1=publish, 0=unpublish, 2=archive, -2=trash.
     * @param bool $queueRefusal Also show a refusal in the message queue: the list's
     *                           state tasks report only a count, never the model error.
     *                           delete() reports it through its own error instead.
     *
     * @return bool True on success.
     *
     * @since  1.0.0
     */
    public function publish(&$pks, $value = 1, bool $queueRefusal = true)
    {
        $value = (int) $value;
        $db = $this->alfaDriver();
        $requested = (array) $pks;
        $ids = array_values(array_filter(array_map('intval', $requested), static fn (int $pk): bool => $pk > 0));
        $result = false;

        // A selection that crosses nothing is written in the transaction that
        // locked its rows and read their states. One that crosses goes to the
        // inventory service, whose state write reads the crossing set again under
        // the service's locks: when another request changed it in between, nothing
        // is written and the selection is judged again.
        for ($attempt = 1; ; ++$attempt) {
            $pks = $requested;

            $db->transactionStart(asSavepoint: true);

            try {
                $crossing = $this->archiveCrossing(ids: $ids, value: $value);

                if ($crossing === []) {
                    // The batch rule: the items marked owed their rebuild by one statement in the state
                    // write's transaction, so the change is never committed unmarked.
                    $this->markChanging(ids: $ids, value: $value);
                    // Let Joomla handle the actual state change in the database
                    $result = parent::publish(pks: $pks, value: $value);

                    // Whether the products sell changed with their state (filter[changed_since]).
                    if ($result) {
                        CommerceChange::mark(db: $db, itemIds: $ids);
                    }
                }

                TransactionState::commitLevel(db: $db);
            } catch (Throwable $e) {
                TransactionState::rollBackLevel(db: $db, failure: $e);

                throw $e;
            }

            if ($crossing === []) {
                break;
            }

            // Any state but the archive, asked for an archived product: refused whole.
            if ($value !== CombinationState::ARCHIVED) {
                $refusal = Text::sprintf('COM_ALFA_ITEM_ARCHIVED_RESTORE_FIRST', implode(', #', $crossing));
                $this->setError(error: $refusal);

                if ($queueRefusal) {
                    Factory::getApplication()->enqueueMessage(msg: $refusal, type: 'error');
                }

                // Nothing changed: an empty list keeps the list's state task from reporting a count.
                $pks = [];

                return false;
            }

            $writeRefused = false;
            $crossingChanged = false;
            $refusal = null;

            try {
                (new InventoryService())->changeItemArchive(
                    itemIds: $crossing,
                    archive: true,
                    write:   function () use (&$pks, $ids, $value, $crossing, &$writeRefused, &$crossingChanged, $db): bool {
                        if ($this->archiveCrossing(ids: $ids, value: $value) !== $crossing) {
                            $crossingChanged = true;

                            throw new RuntimeException(
                                'The archived status of products #' . implode(', #', $ids)
                                . ' changed while the change was being made; nothing was changed.',
                            );
                        }

                        $this->markChanging(ids: $ids, value: $value);
                        $written = (bool) parent::publish(pks: $pks, value: $value);

                        if (!$written || array_diff($crossing, array_map('intval', (array) $pks)) !== []) {
                            $writeRefused = true;

                            throw new RuntimeException(
                                'The state of products #' . implode(', #', $crossing) . ' was not written.',
                            );
                        }

                        (new CartRepository(db: $db))->removeLinesForItems(itemIds: $crossing);

                        return true;
                    },
                    context: InventoryContext::ambient(),
                );

                $result = true;
            } catch (InventoryUnitRetirementException $held) {
                $refusal = $this->stockHeldMessage(
                    key:      'COM_ALFA_ITEM_ARCHIVE_STOCK_HELD',
                    itemId:   $held->itemId,
                    blockers: $held->blockers,
                );
            } catch (InventoryProjectionMismatchException) {
                $refusal = Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE');
            } catch (Throwable $e) {
                if ($crossingChanged && $attempt < self::ARCHIVE_ATTEMPTS) {
                    continue;
                }

                if (!$writeRefused) {
                    throw $e;
                }

                // The state write reported its own reason; nothing changed.
                $pks = [];

                return false;
            }

            if ($refusal !== null) {
                $this->setError(error: $refusal);

                if ($queueRefusal) {
                    Factory::getApplication()->enqueueMessage(msg: $refusal, type: 'error');
                }

                // Nothing changed: an empty list keeps the list's state task from reporting a count.
                $pks = [];

                return false;
            }

            break;
        }

        if (!$result) {
            return false;
        }

        // parent::publish() may rewrite $pks, so read the keys only afterwards.
        $itemIds = array_values(
            array_filter(
                array_map('intval', (array) $pks),
                static fn (int $pk): bool => $pk > 0,
            ),
        );

        if ($itemIds === []) {
            return true;
        }

        $projectionManager = new ProjectionManager();

        if ((int) $value === 1) {
            // Re-published: rebuild the batch's projection rows so the items re-enter the catalog, now or by the
            // background work when the work policy leaves them there.
            if (!$projectionManager->syncItems(itemIds: $itemIds)) {
                $this->alfaSayCatalogueFollows();
            }
        } else {
            // Unpublished, trashed or archived: remove them from the catalog immediately.
            $projectionManager->deleteForItems(itemIds: $itemIds);
        }

        // The membership changed, so the cached trees are wrong
        //
        // CategoryHelper caches category trees AND their product counts
        // persistently, with a hard-coded one-year lifetime and caching forced
        // on regardless of the site's global setting. save() and
        // batchCategory() already clear it when they change which items belong
        // where; publishing, unpublishing, trashing, archiving and deleting
        // change which items COUNT as members, which is the same fact from the
        // tree's point of view.
        //
        // Cleared unconditionally rather than only for items that have
        // categories: clearCache() cleans the whole group in one call whatever
        // id it is given, over-invalidating is harmless, and under-invalidating
        // keeps a trashed or deleted product counted.
        CategoryHelper::clearCache();

        return true;
    }

    /**
     * A product featured or taken off the featured ones from the list changed a field of its own: it is marked changed
     * (filter[changed_since]) in the transaction of the change, as its save marks it.
     *
     * @param int[] $ids The products whose flag changed.
     *
     *
     * @since  3.0.0
     */
    protected function featuredChanged(array $ids): void
    {
        CommerceChange::mark(db: $this->alfaDriver(), itemIds: $ids);
    }

    /**
     * Restore archived products to the active catalogue: the one way out of the
     * archive.
     *
     * An archived product is a retired identity kept for the history of earlier
     * orders, so bringing it back is a lifecycle transition, not a change of
     * visibility. Each product is judged on its own, in ascending id order, by the
     * inventory service under its own locks: while the product has current
     * combinations its own stock must be clear (every record at zero, nothing
     * reserved, no open reservation, no pending stock effect, no open order line
     * still to be fulfilled from it); its stock figures must agree with its stock
     * records; and no stock unit of it may be held until its figures are repaired.
     * A product that passes is written unpublished, with one 'unarchive'
     * operation; no stock record, movement, reservation, figure or historical
     * identity changes. It is then an ordinary current product: it can be
     * published, given combinations and sold under the normal rules.
     *
     * Every outcome is reported in the message queue, one message per product: a
     * restored product, a product that is not archived (a warning; nothing to do),
     * or a refusal naming its reason (an error; the product stays archived). A
     * restore that fails for any other reason (a lock that could not be taken, a
     * plugin failing on the state change) is rolled back, reported as not
     * restored and logged. The other products of the request proceed either way.
     * The refusals are also the model error.
     *
     * @param array $pks The products to restore; on return, the products restored.
     *
     * @return bool True when no product was refused.
     *
     * @since  2.0.0
     */
    public function restoreArchived(array &$pks): bool
    {
        $app = Factory::getApplication();
        $db = $this->getDatabase();
        $service = new InventoryService();
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $pks),
            static fn (int $pk): bool => $pk > 0,
        )));
        sort($ids);
        $restored = [];
        $refusals = [];

        /** The stored state of a product, read under its row lock when asked; null when it does not exist. */
        $stateOf = static function (int $itemId, bool $lock) use ($db): mixed {
            $query = $db->getQuery(new: true)
                ->select(columns: $db->quoteName(name: 'state'))
                ->from(table: $db->quoteName(name: '#__alfa_items'))
                ->where(conditions: $db->quoteName(name: 'id') . ' = ' . $itemId);
            $row = $db->setQuery(query: $lock ? (string) $query . ' FOR UPDATE' : $query)->loadRow();

            return $row === null ? null : $row[0];
        };

        foreach ($ids as $itemId) {
            $stored = $stateOf(itemId: $itemId, lock: false);

            if ($stored !== null && CombinationState::isCurrent(state: $stored)) {
                $app->enqueueMessage(msg: Text::sprintf('COM_ALFA_ITEM_RESTORE_NOT_ARCHIVED', $itemId), type: 'warning');

                continue;
            }

            $notArchived = false;
            $writeRefused = false;
            $errorsBefore = \count($this->getErrors());
            $refusal = null;

            try {
                $service->changeItemArchive(
                    itemIds: [$itemId],
                    archive: false,
                    write:   function () use ($itemId, $stateOf, &$notArchived, &$writeRefused): bool {
                        // Read under the lock on the product row the inventory service holds.
                        if (CombinationState::isCurrent(state: $stateOf(itemId: $itemId, lock: true))) {
                            $notArchived = true;

                            throw new RuntimeException(message: 'Product #' . $itemId . ' is no longer archived; nothing was changed.');
                        }

                        $target = [$itemId];
                        $written = (bool) parent::publish(pks: $target, value: CombinationState::UNPUBLISHED);

                        if (!$written || !\in_array($itemId, array_map('intval', $target), true)) {
                            $writeRefused = true;

                            throw new RuntimeException(message: 'The state of product #' . $itemId . ' was not written.');
                        }

                        return true;
                    },
                    context: InventoryContext::ambient(),
                );
            } catch (InventoryUnitRetirementException $held) {
                $refusal = $this->stockHeldMessage(
                    key:      'COM_ALFA_ITEM_RESTORE_STOCK_HELD',
                    itemId:   $held->itemId,
                    blockers: $held->blockers,
                );
            } catch (InventoryProjectionMismatchException) {
                $refusal = Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE');
            } catch (InventoryIntegrityException $integrity) {
                $refusal = $integrity->operatorMessage();
            } catch (InventoryUnitException $unit) {
                $refusal = $unit->operatorMessage();
            } catch (Throwable $e) {
                if ($notArchived) {
                    $app->enqueueMessage(msg: Text::sprintf('COM_ALFA_ITEM_RESTORE_NOT_ARCHIVED', $itemId), type: 'warning');

                    continue;
                }

                if ($writeRefused) {
                    // The state write reported its own reason (a checked-out product is
                    // named by the platform); nothing changed.
                    $errors = array_slice($this->getErrors(), $errorsBefore);
                    $last = end($errors);
                    $refusal = \is_string($last) && $last !== '' ? $last : Text::sprintf('COM_ALFA_ITEM_RESTORE_FAILED', $itemId);
                } else {
                    // Anything else (a lock that could not be taken, a plugin failing on
                    // the state change) rolled this product's change back: it stays
                    // archived, the detail goes to the log, and the request goes on.
                    Log::add(
                        entry:    'Product ' . $itemId . ' was not restored to the active catalogue: '
                                  . $e::class . ': ' . ErrorText::of($e),
                        priority: Log::ERROR,
                        category: 'com_alfa.inventory',
                    );
                    $refusal = Text::sprintf('COM_ALFA_ITEM_RESTORE_FAILED', $itemId);
                }
            }

            if ($refusal !== null) {
                $refusals[] = $refusal;

                if ($refusal !== '') {
                    $app->enqueueMessage(msg: $refusal, type: 'error');
                }

                continue;
            }

            $restored[] = $itemId;
            $app->enqueueMessage(msg: Text::sprintf('COM_ALFA_ITEM_RESTORED_TO_CATALOGUE', $itemId), type: 'message');
        }

        // A restored product counts again in the category trees once published.
        if ($restored !== []) {
            CategoryHelper::clearCache();
        }

        if ($refusals !== []) {
            $this->setError(error: trim(implode(' ', $refusals)));
        }

        $pks = $restored;

        return $refusals === [];
    }

    /**
     * The requested products whose archived status a state change crosses: the
     * current ones for the archived state, the archived ones for any other state.
     *
     * Their rows are read under an exclusive lock (FOR UPDATE), held until the
     * caller's transaction ends, so the answer stays true for the state write
     * made in that transaction.
     *
     * @param int[] $ids The requested products (positive ids).
     * @param int $value The target state.
     *
     * @return int[] The crossing products, ascending.
     *
     * @since  2.0.0
     */
    private function archiveCrossing(array $ids, int $value): array
    {
        if ($ids === []) {
            return [];
        }

        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'state']))
            ->from($db->quoteName('#__alfa_items'))
            ->where($db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $ids)) . ')')
            ->order($db->quoteName('id'));
        $crossing = [];

        foreach ($db->setQuery(query: (string) $query . ' FOR UPDATE')->loadObjectList() ?: [] as $row) {
            if (CombinationState::isCurrent(state: $row->state) === ($value === CombinationState::ARCHIVED)) {
                $crossing[] = (int) $row->id;
            }
        }

        return $crossing;
    }

    /**
     * Mark owed their rebuild the products a state write is about to change (the batch rule): those whose state
     * is not the target yet, read in the write's transaction, by one statement per 1,000 ids. A product already in the
     * target state is left out of the write by the framework (AdminModel::publish()) and out of the rebuild after it,
     * so it is not marked either.
     *
     * @param int[] $ids The selection.
     * @param int $value The target state.
     *
     * @since  2.2.0
     */
    private function markChanging(array $ids, int $value): void
    {
        if ($ids === []) {
            return;
        }

        $db = $this->getDatabase();
        $changing = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $ids)) . ')')
                ->where($db->quoteName('state') . ' <> ' . (int) $value),
        )->loadColumn() ?: [];

        ProjectionManager::mark(itemIds: array_map('intval', $changing));
    }

    /**
     * The state a save moves a product to when that move crosses the archive,
     * or null when the save leaves the product's archived status as it is.
     *
     * A new product crosses only when it is posted as archived. A save that
     * carries no state never crosses.
     *
     * @param int $pk The product being saved; 0 for a new one.
     * @param array $data The save data.
     *
     * @return int|null The posted state, or null.
     *
     * @since  2.0.0
     */
    private function postedArchiveMove(int $pk, array $data): ?int
    {
        if (!\array_key_exists('state', $data) || !is_numeric($data['state'])) {
            return null;
        }

        $posted = (int) $data['state'];

        if ($pk <= 0) {
            return $posted === CombinationState::ARCHIVED ? $posted : null;
        }

        $db = $this->getDatabase();
        $stored = $db->setQuery(
            query: $db->getQuery(true)
                ->select($db->quoteName('state'))
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' = ' . $pk),
        )->loadRow();

        if ($stored === null) {
            return null;
        }

        return CombinationState::isCurrent(state: $stored[0]) === CombinationState::isCurrent(state: $posted)
            ? null
            : $posted;
    }

    /**
     * The refusals of the quantity rules a save posts, with every posted rule
     * normalised in the save data.
     *
     * Only the rules the save posts are read. Each is parsed exactly: a number
     * with at most 8 decimal places and 16 digits before the decimal point. One
     * that is not such a number, or is below zero, is refused naming its field.
     * An empty or zero minimum is 1, an empty step is 1 and an empty or zero
     * maximum is no limit; a step of zero is refused.
     *
     * The resulting set is judged only when it differs exactly from the stored
     * one, or the product is new, so rules stored earlier never block an edit that
     * leaves them as they are. A minimum above the maximum, and rules that leave no
     * whole quantity a cart line can hold, are refused. Every current combination
     * that inherits a rule this save changes is judged by the rules it would then
     * sell under, and a refusal names it.
     *
     * @param int $pk The product being saved; 0 for a new one.
     * @param array $data The save data; each posted rule is replaced by its exact
     *                    canonical form (NULL for no maximum).
     * @param Form|null $form The item form, for the field labels.
     * @param string|null $at Set to the JSON pointer of the rule refused (/quantity_min, /quantity_step,
     *                        /quantity_max).
     *
     * @return list<string> The refusals; empty when the rules may be saved.
     *
     * @since  2.0.0
     */
    private function quantityRuleRefusals(int $pk, array &$data, ?Form $form, ?string &$at = null): array
    {
        $posted = array_values(array_filter(
            self::QUANTITY_RULES,
            static fn (string $rule): bool => \array_key_exists($rule, $data),
        ));

        if ($posted === []) {
            return [];
        }

        $db = $this->getDatabase();
        $stored = null;

        if ($pk > 0) {
            $stored = $db->setQuery(
                query: $db->getQuery(new: true)
                    ->select(columns: $db->quoteName(name: self::QUANTITY_RULES))
                    ->from(table: $db->quoteName(name: '#__alfa_items'))
                    ->where(conditions: $db->quoteName(name: 'id') . ' = ' . $pk),
            )->loadAssoc() ?: null;
        }

        $one = QuantityDecimal::canonical(value: 1);
        $rules = [];
        $refusals = [];

        foreach (self::QUANTITY_RULES as $rule) {
            // A rule the save does not post stands as stored; a new product takes the defaults.
            if (!\in_array($rule, $posted, true)) {
                $current = $stored === null ? ($rule === 'quantity_max' ? null : $one) : $stored[$rule];
                $rules[$rule] = $current === null ? null : QuantityDecimal::canonical(value: $current);

                continue;
            }

            $value = $data[$rule];
            $blank = $value === null || (\is_string($value) && trim($value) === '');
            $parsed = $blank ? null : QuantityDecimal::parse(value: $value);

            if (!$blank && ($parsed === null || QuantityDecimal::isNegative(a: $parsed))) {
                $label = $form instanceof Form ? (string) $form->getFieldAttribute(name: $rule, attribute: 'label') : '';
                $refusals[] = Text::sprintf('COM_ALFA_ITEM_QUANTITY_RULE_INVALID', Text::_($label !== '' ? $label : $rule));
                $at ??= '/' . $rule;

                continue;
            }

            $zero = !$blank && QuantityDecimal::isZero(a: $parsed);

            // A zero step is kept, to be refused below.
            $rules[$rule] = match ($rule) {
                'quantity_min' => $blank || $zero ? $one : $parsed,
                'quantity_max' => $blank || $zero ? null : $parsed,
                default => $blank ? $one : $parsed,
            };
            $data[$rule] = $rules[$rule];
        }

        if ($refusals !== []) {
            return $refusals;
        }

        /** Whether two rules are the same exact quantity (both absent included). */
        $same = static fn (?string $a, ?string $b): bool => $a === null || $b === null
            ? $a === $b
            : QuantityDecimal::compare(a: $a, b: $b) === 0;

        $changed = array_values(array_filter(
            self::QUANTITY_RULES,
            static fn (string $rule): bool => $stored === null || !$same(
                a: $rules[$rule],
                b: $stored[$rule] === null ? null : QuantityDecimal::canonical(value: $stored[$rule]),
            ),
        ));

        if ($changed === []) {
            return [];
        }

        // The rules together refuse: the first one this save changed is the field.
        $at = '/' . $changed[0];
        $reason = $this->quantityRuleReason(
            min:  $rules['quantity_min'],
            step: $rules['quantity_step'],
            max:  $rules['quantity_max'],
        );

        if ($reason !== null || $pk <= 0) {
            return $reason === null ? [] : [$reason];
        }

        // Every current combination that inherits a changed rule sells under the new one.
        $combinations = $db->setQuery(
            query: $db->getQuery(new: true)
                ->select(columns: $db->quoteName(name: array_merge(['id'], self::QUANTITY_RULES)))
                ->from(table: $db->quoteName(name: '#__alfa_item_combinations'))
                ->where(conditions: $db->quoteName(name: 'item_id') . ' = ' . $pk)
                ->where(conditions: CombinationState::currentSql(column: $db->quoteName(name: 'state')))
                ->order(columns: $db->quoteName(name: 'id')),
        )->loadAssocList() ?: [];

        foreach ($combinations as $combination) {
            $inherits = false;

            foreach ($changed as $rule) {
                $own = $combination[$rule] === null ? null : QuantityDecimal::parse(value: $combination[$rule]);

                if ($own === null || QuantityDecimal::isZero(a: $own)) {
                    $inherits = true;

                    break;
                }
            }

            if (!$inherits) {
                continue;
            }

            $reason = $this->quantityRuleReason(
                min:  CartQuantityPolicy::ruleValue(combination: $combination['quantity_min'], item: $rules['quantity_min']),
                step: CartQuantityPolicy::ruleValue(combination: $combination['quantity_step'], item: $rules['quantity_step']),
                max:  CartQuantityPolicy::ruleValue(combination: $combination['quantity_max'], item: $rules['quantity_max']),
            );

            if ($reason !== null) {
                $refusals[] = Text::sprintf(
                    'COM_ALFA_ITEM_QUANTITY_RULES_VARIANT_REFUSED',
                    htmlspecialchars(
                        string:   InventoryUnitException::labelFor(itemId: $pk, combinationId: (int) $combination['id']),
                        flags:    ENT_QUOTES,
                        encoding: 'UTF-8',
                    ),
                    $reason,
                );
            }
        }

        return $refusals;
    }

    /**
     * Why a set of quantity rules cannot be sold under, or null when it can.
     *
     * A cart line holds whole units, so the rules sell the whole multiples of the
     * step from the minimum up to the maximum; rules that leave none are refused.
     * Every comparison is exact.
     *
     * @param string $min The minimum, canonical.
     * @param string $step The step, canonical.
     * @param string|null $max The maximum, canonical; null or zero for no limit.
     *
     * @return string|null The translated reason, or null.
     *
     * @since  2.0.0
     */
    private function quantityRuleReason(string $min, string $step, ?string $max): ?string
    {
        $limited = $max !== null && !QuantityDecimal::isZero(a: $max);

        if (QuantityDecimal::isZero(a: $step)) {
            return Text::_('COM_ALFA_ITEM_QUANTITY_STEP_ZERO');
        }

        if ($limited && QuantityDecimal::compare(a: $min, b: $max) > 0) {
            return Text::sprintf(
                'COM_ALFA_ITEM_QUANTITY_MIN_ABOVE_MAX',
                QuantityDecimal::display(a: $min),
                QuantityDecimal::display(a: $max),
            );
        }

        if (CartQuantityPolicy::saleMinimum(min: $min, step: $step, max: $limited ? $max : QuantityDecimal::ZERO) === null) {
            return Text::sprintf(
                'COM_ALFA_ITEM_QUANTITY_RULES_UNORDERABLE',
                QuantityDecimal::display(a: $min),
                QuantityDecimal::display(a: $step),
                $limited ? QuantityDecimal::display(a: $max) : Text::_('COM_ALFA_ITEM_QUANTITY_NO_MAXIMUM'),
            );
        }

        return null;
    }

    /**
     * The sale rules of a product as stored: its quantity rules in their exact
     * canonical form (null for no maximum), its backorder action normalised and its
     * safety stock. Two readings compare equal exactly when no rule that decides a
     * stock verdict changed in between.
     *
     * @param int $itemId The product.
     *
     * @return array<string, mixed>|null Null when the product does not exist.
     *
     * @since  2.0.0
     */
    private function saleRuleFacts(int $itemId): ?array
    {
        $db = $this->getDatabase();
        $row = $db->setQuery(
            query: $db->getQuery(new: true)
                ->select(columns: $db->quoteName(name: array_merge(self::QUANTITY_RULES, ['backorder', 'min_qty'])))
                ->from(table: $db->quoteName(name: '#__alfa_items'))
                ->where(conditions: $db->quoteName(name: 'id') . ' = ' . $itemId),
        )->loadAssoc();

        if (!$row) {
            return null;
        }

        foreach (self::QUANTITY_RULES as $rule) {
            $row[$rule] = $row[$rule] === null ? null : QuantityDecimal::canonical(value: $row[$rule]);
        }

        $row['backorder'] = BackorderPolicy::normaliseStoredValue(value: $row['backorder']);

        return $row;
    }

    /**
     * The item screen's Options and Informational lists saved with the product, through ItemOptionService: each option
     * still on the product takes its posted price change (an operation without a numeric amount, or a fixed amount's
     * base outside start and final, is no price change, as the list's inputs mean it) and its posted place; the options
     * removed in the list go; the specifications removed in the list go and the others take their posted order (one
     * not posted keeps its place after them). The two lists are written as two steps: a refused option list leaves the
     * specifications' changes standing, as the screen saves them apart.
     *
     * @param int $itemId The product.
     * @param array $data The save's data: options, deleted_option_value_ids, info_values, deleted_info_value_ids.
     * @param ItemWriteService $write The write, told the refusals.
     *
     * @since  3.0.0
     */
    private function saveOptionLists(int $itemId, array $data, ItemWriteService $write): void
    {
        $ids = static fn (mixed $list): array => array_values(array_unique(array_filter(array_map('intval', \is_array($list) ? $list : explode(',', (string) $list)), static fn (int $id): bool => $id > 0)));
        $current = array_column(ItemOptionService::options(itemId: $itemId), 'value_id');
        $deleted = array_values(array_intersect($ids($data['deleted_option_value_ids'] ?? ''), $current));
        $options = ItemOptionService::of(itemId: $itemId);
        $order = [];

        if ($deleted !== []) {
            $options->remove(valueIds: $deleted);
        }

        foreach ((array) ($data['options'] ?? []) as $valueId => $delta) {
            $valueId = (int) $valueId;

            // A row of an option no longer on the product (removed elsewhere since the form was drawn) is passed over.
            if (!\in_array($valueId, $current, true) || \in_array($valueId, $deleted, true)) {
                continue;
            }

            $delta = (array) $delta;
            $operation = \in_array($delta['operation'] ?? '', ItemOptionService::OPERATIONS, true) ? (string) $delta['operation'] : null;
            $amount = trim((string) ($delta['amount'] ?? ''));

            if ($amount === '' || !is_numeric($amount)) {
                $operation = null;
            }

            $applyOn = \in_array($delta['apply_on'] ?? '', ItemOptionService::APPLY_ON, true) ? (string) $delta['apply_on'] : null;
            $options->change(valueId: $valueId, operation: $operation, amount: $operation === null ? null : $amount, applyOn: $applyOn);
            $order[] = $valueId;
        }

        if ($order !== []) {
            $options->order(valueIds: $order);
        }

        $result = $options->save();

        if (!$result->saved) {
            foreach ($result->refusals as $refusal) {
                $write->warn($refusal->sentence, 'error');
            }

            $write->warn(Text::_('COM_ALFA_ITEM_OPTIONS_NOT_SAVED'), 'error');
        }

        $specifications = array_column(ItemOptionService::specifications(itemId: $itemId), 'value_id');
        $removed = $ids($data['deleted_info_value_ids'] ?? '');
        $posted = $ids($data['info_values'] ?? []);

        if ($removed === [] && $posted === []) {
            return;
        }

        $kept = array_values(array_diff($specifications, $removed));
        $result = ItemOptionService::of(itemId: $itemId)
            ->informational(valueIds: array_merge(array_values(array_intersect($posted, $kept)), array_values(array_diff($kept, $posted))))
            ->save();

        foreach ($result->refusals as $refusal) {
            $write->warn($refusal->sentence, 'error');
        }
    }

    /**
     * Apply the item form's changed stock figures through the inventory kernel.
     *
     * Extracted so the caller can catch a kernel refusal without swallowing
     * anything else in the save. Throws what the kernel throws, and a
     * RuntimeException naming the reason when a changed figure cannot be applied.
     *
     * A FIGURE THE OPERATOR DID NOT TOUCH IS NOT A COMMAND.
     *
     * `items.stock` is a projection, never authority: physical quantity enters
     * and leaves only through a movement. Each posted figure is compared with the
     * figure it was rendered with, and an untouched figure issues nothing, so a
     * form left open while stock sells cannot put the sold units back.
     *
     * A changed figure is a TARGET: the kernel converges the location to it under
     * the stock row's lock, so a second submit of the same form, or a figure that
     * is already true, moves nothing. The plain figure stands for the default
     * location, and only while the product is stocked at one location at most.
     * The changed figures apply in one transaction that first locks the product's
     * stock records, in the inventory service's lock order: every location
     * converges, or none does.
     *
     * @param int $itemId The saved product.
     * @param array|null $locationStock Per-location figures keyed by location id, or null.
     * @param bool $stockProvided Whether a plain figure was posted.
     * @param float|null $stockRequested The plain figure, or null when none was posted.
     * @param array|null $stockBaseline The figure each input was rendered with, keyed by
     *                                  location id (0 = the single figure); null for a
     *                                  programmatic save, whose figures are compared with
     *                                  the stored product figure and the stock records.
     *
     *
     * @throws RuntimeException When a changed figure cannot be applied.
     *
     * @since  2.0.0
     */
    private function applyStockAdapter(
        int $itemId,
        ?array $locationStock,
        bool $stockProvided,
        ?float $stockRequested,
        ?array $stockBaseline = null,
    ): void {
        $baseline = $stockBaseline ?? $this->implicitStockBaseline(
            itemId:        $itemId,
            locationStock: $locationStock,
            storedStock:   $this->storedStockFigure(itemId: $itemId),
        );

        $changed = self::changedStockFigures(
            locationStock:  $locationStock,
            stockProvided:  $stockProvided,
            stockRequested: $stockRequested,
            baseline:       $baseline,
        );

        if ($changed['unbased'] !== []) {
            throw new RuntimeException(Text::_('COM_ALFA_INLINE_STOCK_INVALID'));
        }

        $service = new InventoryService();
        $targets = $changed['locations'];

        if ($changed['plain'] !== null) {
            $locations = \count((new InventoryAvailabilityService())->locationBreakdown(itemId: $itemId));

            if ($locations > 1) {
                throw new RuntimeException(Text::sprintf('COM_ALFA_ITEM_STOCK_PLAIN_AMBIGUOUS', $locations));
            }

            $targets = [$service->defaultLocationId() => $changed['plain']];
        }

        if ($targets === []) {
            return;
        }

        // One adjustment, the changed figures its lines: every location converges, or none does.
        $adjustment = InventoryCommands::adjust()->source(type: 'catalog_edit', id: $itemId)->by(context: InventoryContext::ambient());

        foreach ($targets as $locationId => $target) {
            $adjustment->set(itemId: $itemId, combinationId: null, locationId: (int) $locationId, quantity: (float) $target);
        }

        $outcome = $adjustment->apply();

        if ($outcome->applied) {
            return;
        }

        // The product is no longer a stock unit of its own.
        if ($outcome->unapplied) {
            throw new RuntimeException($this->unappliedStockReason(itemId: $itemId));
        }

        // A figure the save's own check passed and the stock records refuse now: the floor in the inventory service's
        // own sentence, any other reason in the save's words.
        foreach ($outcome->problemsAsStated() as $problem) {
            if (($problem['code'] ?? '') === 'reserved_floor') {
                throw new InventoryReservedFloorException(
                    itemId: $itemId,
                    combinationId: 0,
                    locationId: (int) $problem['location_id'],
                    onHand: (float) $problem['on_hand'],
                    reserved: (float) $problem['reserved'],
                    requested: (float) $problem['requested'],
                    minimum: (float) $problem['minimum'],
                    command: 'adjust',
                );
            }
        }

        if ($outcome->problems !== []) {
            throw new RuntimeException(implode(' ', $this->targetRefusals(problems: $outcome->problemsAsStated())));
        }

        throw $outcome->failure ?? new RuntimeException($this->unappliedStockReason(itemId: $itemId));
    }

    /**
     * What a save asks of the inventory service, and every refusal that can be
     * known before the row is written.
     *
     * Every change of an existing product's tracking setting is written by the
     * inventory service (flagChange). It is a TRANSITION only when it changes
     * some unit's effective tracking: a plain product's own unit, or the
     * combinations that inherit the product's setting. A new product is never a
     * transition; its stored setting is what the save writes. Without a
     * transition, the changed figures of a product that tracks stock and has no
     * combinations are the stock commands of the save; a figure without a
     * rendering for a product that will not track stock is refused, since it
     * would change nothing.
     *
     * A switch to untracked is refused while a unit it takes off still has open
     * reservations and, when it has none, while open order lines placed as stock
     * claims still have quantity to be delivered from it, naming how many lines
     * and orders: the operator completes or cancels those orders, or removes
     * those lines, and switches again.
     *
     * @param int $pk The product being saved; 0 for a new one.
     * @param array $data The save data.
     * @param bool $stockProvided Whether a plain figure was posted.
     * @param string $stockRaw The plain figure as posted, trimmed.
     * @param float|null $stockRequested The plain figure, or null when there is none.
     * @param array|null $locationStock Per-location figures keyed by location id, or null.
     * @param array|null $stockBaseline The rendered figures, or null for a programmatic save.
     *
     * @return array{refusals: list<string>, flagChange: bool, transition: ?string, flag: ?int, openings: ?array<int, float>, baseline: array<int, string>}
     *
     * @since  2.0.0
     */
    private function stockSavePlan(
        int $pk,
        array $data,
        bool $stockProvided,
        string $stockRaw,
        ?float $stockRequested,
        ?array $locationStock,
        ?array $stockBaseline,
    ): array {
        $db = $this->getDatabase();
        $service = new InventoryService();
        $plan = ['refusals' => [], 'flagChange' => false, 'transition' => null, 'flag' => null, 'openings' => null, 'baseline' => []];

        // What is stored now: the product's tracking and stock figure, and which of
        // its current combinations inherit its tracking. An archived combination
        // is kept only for order history: it is not one of the product's stock
        // units, so it neither makes the product combination-bearing nor counts
        // among the combinations a tracking switch affects.
        $stored = null;
        $bearsCombinations = false;
        $inheriting = [];

        if ($pk > 0) {
            $stored = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['manage_stock', 'stock']))
                    ->from($db->quoteName('#__alfa_items'))
                    ->where($db->quoteName('id') . ' = ' . $pk),
            )->loadObject() ?: null;

            $combinations = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id', 'manage_stock']))
                    ->from($db->quoteName('#__alfa_item_combinations'))
                    ->where($db->quoteName('item_id') . ' = ' . $pk)
                    ->where(CombinationState::currentSql(column: $db->quoteName('state'))),
            )->loadObjectList() ?: [];

            foreach ($combinations as $combination) {
                $bearsCombinations = true;

                if ($combination->manage_stock === null) {
                    $inheriting[] = (int) $combination->id;
                }
            }
        }

        $storedFlag = (int) ($stored->manage_stock ?? 0) === 1 ? 1 : 0;
        $postedFlag = \array_key_exists('manage_stock', $data) ? ((int) $data['manage_stock'] === 1 ? 1 : 0) : null;
        $storedStock = $stored?->stock === null ? null : (float) $stored->stock;
        $plan['flag'] = $postedFlag;
        $plan['flagChange'] = $stored !== null && $postedFlag !== null && $postedFlag !== $storedFlag;

        if ($plan['flagChange'] && (!$bearsCombinations || $inheriting !== [])) {
            $plan['transition'] = $postedFlag === 1 ? 'on' : 'off';
        }

        // A new product takes the schema default (tracked) unless the save says otherwise.
        $trackedAfter = ($postedFlag ?? ($pk > 0 ? $storedFlag : 1)) === 1;
        $figuresApply = !$bearsCombinations && $plan['transition'] === null && $trackedAfter;

        // A figure that is not a number is refused rather than read as zero.
        $invalid = $stockProvided && $stockRaw !== '' && !is_numeric($stockRaw);

        foreach ($locationStock ?? [] as $value) {
            if ($value !== null && (!\is_scalar($value) || (trim((string) $value) !== '' && !is_numeric(trim((string) $value))))) {
                $invalid = true;
            }
        }

        if ($invalid) {
            $plan['refusals'] = [Text::_('COM_ALFA_INLINE_STOCK_INVALID')];

            return $plan;
        }

        $plan['baseline'] = $stockBaseline ?? $this->implicitStockBaseline(
            itemId:        $pk,
            locationStock: $locationStock,
            storedStock:   $storedStock,
        );

        $changed = self::changedStockFigures(
            locationStock:  $locationStock,
            stockProvided:  $stockProvided,
            stockRequested: $stockRequested,
            baseline:       $plan['baseline'],
        );
        $hasChanged = $changed['plain'] !== null || $changed['locations'] !== [];

        // A rendering always carries the figure each input was rendered with.
        if (($figuresApply || $bearsCombinations) && $changed['unbased'] !== []) {
            $plan['refusals'] = [Text::_('COM_ALFA_INLINE_STOCK_INVALID')];

            return $plan;
        }

        // A product with combinations holds its stock on them.
        if ($bearsCombinations && $hasChanged) {
            $plan['refusals'] = [Text::_('COM_ALFA_ITEM_STOCK_VARIANTS_OWN')];

            return $plan;
        }

        // A figure sent without a rendering for a product that will not track stock
        // would change nothing, so it is refused instead of being dropped.
        if ($stockBaseline === null && !$trackedAfter && $hasChanged) {
            $plan['refusals'] = [Text::sprintf(
                'COM_ALFA_ITEM_STOCK_NOT_APPLIED',
                Text::_('COM_ALFA_COMBI_STOCK_REASON_UNTRACKED'),
            )];

            return $plan;
        }

        // The plain figure stands for one location only.
        if ($figuresApply && $changed['plain'] !== null) {
            $locations = \count((new InventoryAvailabilityService())->locationBreakdown(itemId: $pk));

            if ($locations > 1) {
                $plan['refusals'] = [Text::sprintf('COM_ALFA_ITEM_STOCK_PLAIN_AMBIGUOUS', $locations)];

                return $plan;
            }
        }

        // A programmatic figure is judged against the stored figure, which is only
        // meaningful while that figure agrees with the stock records.
        if ($figuresApply && $hasChanged && $stockBaseline === null && $pk > 0
            && !$this->projectionsAgree(itemId: $pk)
        ) {
            $plan['refusals'] = [Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE')];

            return $plan;
        }

        if ($plan['transition'] === 'on') {
            if ($bearsCombinations) {
                $plan['refusals'] = [Text::sprintf('COM_ALFA_ITEM_TRACKING_ON_VARIANTS_INHERIT', \count($inheriting))];

                return $plan;
            }

            if (!$this->projectionsAgree(itemId: $pk)) {
                $plan['refusals'] = [Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE')];

                return $plan;
            }

            $plan['openings'] = $this->openingTargets(
                itemId:         $pk,
                stockRequested: $stockRequested,
                locationStock:  $locationStock,
            );

            if ($plan['openings'] === null) {
                $plan['refusals'] = [Text::_('COM_ALFA_INVENTORY_TRACKING_OPENING_REQUIRED')];

                return $plan;
            }

            $plan['refusals'] = $this->targetRefusals(
                problems: $service->validateTargets(
                    itemId:        $pk,
                    combinationId: null,
                    targets:       $plan['openings'],
                    assumeTracked: true,
                ),
            );

            if ($plan['refusals'] !== []) {
                return $plan;
            }
        }

        if ($plan['transition'] === 'off') {
            if (!$this->projectionsAgree(itemId: $pk)) {
                $plan['refusals'] = [Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE')];

                return $plan;
            }

            // The units the switch takes off: the product's own, or every current
            // combination that inherits its setting.
            $goingOff = $bearsCombinations ? $inheriting : [0];

            $reserved = $service->countActiveReservations(
                itemId:         $pk,
                combinationIds: $goingOff,
                lock:           false,
            );

            if ($reserved > 0) {
                $plan['refusals'] = [Text::sprintf('COM_ALFA_INVENTORY_TRACKING_OFF_RESERVED', $reserved)];

                return $plan;
            }

            // An open order line placed as a stock claim deducts the stock of its
            // unit when it is fulfilled, reserved or not, so the unit keeps
            // tracking stock while such a line still has quantity to deliver.
            $relying = $service->relyingOpenLines(
                itemId:         $pk,
                combinationIds: $goingOff,
                lock:           false,
            );

            if ($relying['lines'] > 0) {
                $plan['refusals'] = [InventoryTrackingException::openLinesText(
                    lines:  $relying['lines'],
                    orders: $relying['orders'],
                )];

                return $plan;
            }
        }

        // A setting that changes no unit's tracking (every combination has its
        // own) is still written by the inventory service, which refuses it while
        // the figures disagree.
        if ($plan['flagChange'] && $plan['transition'] === null && !$this->projectionsAgree(itemId: $pk)) {
            $plan['refusals'] = [Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE')];

            return $plan;
        }

        // The changed figures of a tracked plain product: a new product's figures
        // are its opening stock, which the inventory service judges against a
        // product that holds no stock yet (item id 0).
        if ($figuresApply && $hasChanged) {
            $targets = $changed['plain'] !== null
                ? [$service->defaultLocationId() => $changed['plain']]
                : $changed['locations'];

            $plan['refusals'] = $this->targetRefusals(
                problems: $service->validateTargets(
                    itemId:        $pk,
                    combinationId: null,
                    targets:       $targets,
                    assumeTracked: false,
                ),
            );

            if ($plan['refusals'] !== []) {
                return $plan;
            }
        }

        // Combination edits carried by the same save.
        if ($pk > 0) {
            $plan['refusals'] = array_values(ItemFieldsAdminHelper::combinationSaveRefusals(
                itemId:                $pk,
                payload:               (array) ($data['combinations'] ?? []),
                deletedCombinationIds: (string) ($data['deleted_combination_ids'] ?? ''),
                // The grid's price cells, judged against the product's prices as this save leaves them.
                productRows:           \is_array($data['prices'] ?? null) ? $data['prices'] : null,
            ));
        }

        return $plan;
    }

    /**
     * The posted stock figures that are commands: each one whose formatted value
     * differs from the figure it is compared with.
     *
     * A per-location breakdown takes precedence over the plain figure, and an
     * empty figure is no figure.
     *
     * @param array|null $locationStock Per-location figures keyed by location id, or null.
     * @param bool $stockProvided Whether a plain figure was posted.
     * @param float|null $stockRequested The plain figure, or null when there is none.
     * @param array $baseline The figures to compare with, keyed by location id
     *                        (0 = the plain figure).
     *
     * @return array{plain: ?float, locations: array<int, float>, unbased: list<int>}
     *                                                                                The changed plain figure, the changed per-location figures, and the
     *                                                                                posted figures that have nothing to be compared with.
     *
     * @since  2.0.0
     */
    private static function changedStockFigures(
        ?array $locationStock,
        bool $stockProvided,
        ?float $stockRequested,
        array $baseline,
    ): array {
        $changed = ['plain' => null, 'locations' => [], 'unbased' => []];

        $rendered = static function (mixed $value): string {
            $figure = \is_scalar($value) ? trim((string) $value) : '';

            return InventoryAvailabilityService::formatQuantity(value: is_numeric($figure) ? (float) $figure : 0.0);
        };

        if ($locationStock !== null) {
            foreach ($locationStock as $locationId => $value) {
                $figure = \is_scalar($value) ? trim((string) $value) : '';

                if ($figure === '' || !is_numeric($figure)) {
                    continue;
                }

                $locationId = (int) $locationId;

                if (!\array_key_exists($locationId, $baseline)) {
                    $changed['unbased'][] = $locationId;

                    continue;
                }

                if (InventoryAvailabilityService::formatQuantity(value: (float) $figure) !== $rendered($baseline[$locationId])) {
                    $changed['locations'][$locationId] = (float) $figure;
                }
            }

            return $changed;
        }

        if ($stockProvided && $stockRequested !== null) {
            if (!\array_key_exists(0, $baseline)) {
                $changed['unbased'][] = 0;
            } elseif (InventoryAvailabilityService::formatQuantity(value: $stockRequested) !== $rendered($baseline[0])) {
                $changed['plain'] = $stockRequested;
            }
        }

        return $changed;
    }

    /**
     * The figures a programmatic save is compared with: the stored product figure
     * for the plain figure, and the stock record of each posted location.
     *
     * @param int $itemId The product; 0 for one not saved yet.
     * @param array|null $locationStock The posted per-location figures, or null.
     * @param float|null $storedStock The stored stock figure; null when there is none.
     *
     * @return array<int, string> Formatted figures keyed by location id (0 = the plain figure).
     *
     * @since  2.0.0
     */
    private function implicitStockBaseline(int $itemId, ?array $locationStock, ?float $storedStock): array
    {
        $baseline = [0 => InventoryAvailabilityService::formatQuantity(value: $storedStock ?? 0.0)];

        if ($locationStock === null) {
            return $baseline;
        }

        $held = [];

        if ($itemId > 0) {
            foreach ((new InventoryAvailabilityService())->byLocation(itemId: $itemId) as $row) {
                $held[(int) $row['location_id']] = (float) $row['physical'];
            }
        }

        foreach (array_keys($locationStock) as $locationId) {
            $baseline[(int) $locationId] = InventoryAvailabilityService::formatQuantity(
                value: $held[(int) $locationId] ?? 0.0,
            );
        }

        return $baseline;
    }

    /**
     * The opening stock a switch to tracked books, per location.
     *
     * Every location the stock field renders, and every location holding a
     * stock record that is not at zero, needs an explicitly entered figure
     * (0 is a figure; an empty input is not). The plain figure stands for the
     * default location while the field renders one location at most.
     *
     * @param int $itemId The product.
     * @param float|null $stockRequested The plain figure, or null when there is none.
     * @param array|null $locationStock Per-location figures keyed by location id, or null.
     *
     * @return array<int, float>|null The openings keyed by location id; null when incomplete.
     *
     * @since  2.0.0
     */
    private function openingTargets(int $itemId, ?float $stockRequested, ?array $locationStock): ?array
    {
        $availability = new InventoryAvailabilityService();
        $required = [];

        foreach ($availability->locationBreakdown(itemId: $itemId) as $row) {
            $required[(int) $row['location_id']] = true;
        }

        foreach ($availability->byLocation(itemId: $itemId) as $row) {
            if (abs((float) $row['physical']) > InventoryAvailabilityService::QUANTITY_TOLERANCE) {
                $required[(int) $row['location_id']] = true;
            }
        }

        if ($locationStock === null) {
            if ($stockRequested === null || \count($required) > 1) {
                return null;
            }

            return [(new InventoryService())->defaultLocationId() => $stockRequested];
        }

        $openings = [];

        foreach ($locationStock as $locationId => $value) {
            $figure = \is_scalar($value) ? trim((string) $value) : '';

            if ($figure !== '' && is_numeric($figure)) {
                $openings[(int) $locationId] = (float) $figure;
            }
        }

        foreach (array_keys($required) as $locationId) {
            if (!\array_key_exists($locationId, $openings)) {
                return null;
            }
        }

        return $openings;
    }

    /**
     * Merchant messages for the problems InventoryService::validateTargets() found.
     *
     * A unit with no stock records behind its figures, and a unit held until its
     * figures are repaired, are worded by the integrity refusal's own text with the
     * figures the problem carries. A figure below what active reservations hold on
     * the location's stock record is worded by the reservation floor refusal's own
     * text, which names the product as typed in the back office and is therefore
     * escaped here, once, for the screen and the API that show it.
     *
     * @param array $problems Each {location_id, code}; for the integrity codes the stock
     *                        and available figures; for the reservation floor the item,
     *                        combination, on-hand, reserved and requested figures.
     *
     * @return list<string>
     *
     * @since  2.0.0
     */
    private function targetRefusals(array $problems): array
    {
        if ($problems === []) {
            return [];
        }

        $db = $this->getDatabase();
        $locationIds = [];

        foreach ($problems as $problem) {
            $locationId = (int) (((array) $problem)['location_id'] ?? 0);

            if ($locationId > 0) {
                $locationIds[$locationId] = $locationId;
            }
        }

        $titles = [];

        if ($locationIds !== []) {
            foreach ($db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['id', 'title']))
                    ->from($db->quoteName('#__alfa_inventory_locations'))
                    ->whereIn($db->quoteName('id'), array_values($locationIds)),
            )->loadObjectList() ?: [] as $location) {
                $titles[(int) $location->id] = (string) $location->title;
            }
        }

        $messages = [];

        foreach ($problems as $problem) {
            $problem = (array) $problem;
            $locationId = (int) ($problem['location_id'] ?? 0);
            $code = (string) ($problem['code'] ?? '');
            $label = $titles[$locationId] ?? ('#' . $locationId);

            $messages[] = match ($code) {
                'location_disabled' => Text::sprintf('COM_ALFA_INVENTORY_TARGET_LOCATION_DISABLED', $label),
                'not_a_location' => Text::sprintf('COM_ALFA_INVENTORY_TARGET_NOT_A_LOCATION', '#' . $locationId),
                'negative_floor' => Text::sprintf('COM_ALFA_INVENTORY_TARGET_NEGATIVE', $label),
                'ledger_missing',
                'integrity_held' => InventoryIntegrityException::refusalText(
                    stock:     isset($problem['stock']) ? (float) $problem['stock'] : null,
                    available: isset($problem['available']) ? (float) $problem['available'] : null,
                    held:      $code === 'integrity_held',
                ),
                'not_tracked' => Text::sprintf('COM_ALFA_ITEM_STOCK_NOT_APPLIED', Text::_('COM_ALFA_COMBI_STOCK_REASON_UNTRACKED')),
                'identity_gone' => Text::sprintf('COM_ALFA_ITEM_STOCK_NOT_APPLIED', Text::_('COM_ALFA_COMBI_STOCK_REASON_GONE')),
                'item_archived' => Text::sprintf('COM_ALFA_ITEM_STOCK_NOT_APPLIED', Text::_('COM_ALFA_ITEM_STOCK_REASON_ARCHIVED')),
                'reserved_floor' => htmlspecialchars(
                    string:   InventoryReservedFloorException::refusalText(
                        itemId:        (int) ($problem['item_id'] ?? 0),
                        combinationId: (int) ($problem['combination_id'] ?? 0),
                        locationId:    $locationId,
                        onHand:        (float) ($problem['on_hand'] ?? 0.0),
                        reserved:      (float) ($problem['reserved'] ?? 0.0),
                        requested:     (float) ($problem['requested'] ?? 0.0),
                    ),
                    flags:    ENT_QUOTES,
                    encoding: 'UTF-8',
                ),
                default => $code,
            };
        }

        return array_values(array_unique($messages));
    }

    /**
     * Report the inventory service's answer to a change of the tracking setting.
     *
     * The service writes the setting, books the opening stock of a switch to
     * tracked and records the operation in one transaction. A refusal there (the
     * stock, or the open orders that rely on it, changed after the pre-flight)
     * leaves the setting as it was while the rest of the save stands, so it is
     * logged and reported as a warning. A switch to untracked that leaves stock
     * records holding quantities says so.
     *
     * @param int $itemId The saved product.
     * @param array|null $result What InventoryService::changeTracking() returned; null when it threw.
     * @param Throwable|null $error What it threw, or null.
     * @param ItemWriteService $write The write, whose warnings the save's caller shows (the screen's messages, the
     *                                REST API's meta.warnings).
     *
     * @since  2.0.0
     */
    private function reportTrackingChange(int $itemId, ?array $result, ?Throwable $error, ItemWriteService $write): void
    {
        if ($error !== null) {
            Log::add(
                entry:    'Item ' . $itemId . ' saved, but its stock tracking was not changed: '
                          . ErrorText::of($error),
                priority: Log::ERROR,
                category: 'com_alfa.inventory',
            );

            $write->warn(
                msg:  Text::sprintf(
                    'COM_ALFA_ITEM_SAVED_TRACKING_REFUSED',
                    $this->inventoryRefusalMessage(error: $error),
                ),
                type: 'warning',
            );

            return;
        }

        if ((int) ($result['kept_rows'] ?? 0) > 0) {
            $write->warn(
                msg:  Text::sprintf(
                    'COM_ALFA_INVENTORY_TRACKING_OFF_STOCK_KEPT',
                    (int) $result['kept_rows'],
                    InventoryAvailabilityService::formatQuantity(value: (float) ($result['kept_on_hand'] ?? 0.0)),
                ),
                type: 'warning',
            );
        }
    }

    /**
     * The merchant message for an inventory refusal.
     *
     * A stock change below what active reservations hold is worded by the
     * reservation floor refusal's translated sentence, escaped once because it
     * names the product as typed in the back office. A switch to untracked
     * refused for the open order lines that still rely on the unit is worded by
     * the tracking refusal's own sentence, which carries two counts and no name.
     *
     * @param Throwable $error What the inventory service threw.
     *
     *
     * @since  2.0.0
     */
    private function inventoryRefusalMessage(Throwable $error): string
    {
        if ($error instanceof InventoryTrackingException) {
            return match ($error->reason) {
                InventoryTrackingException::RESERVED => Text::sprintf(
                    'COM_ALFA_INVENTORY_TRACKING_OFF_RESERVED',
                    $error->count,
                ),
                InventoryTrackingException::OPEN_LINES => InventoryTrackingException::openLinesText(
                    lines:  $error->count,
                    orders: $error->orders,
                ),
                InventoryTrackingException::OPENING_REQUIRED => Text::_('COM_ALFA_INVENTORY_TRACKING_OPENING_REQUIRED'),
                InventoryTrackingException::VARIANTS_INHERIT => Text::sprintf(
                    'COM_ALFA_ITEM_TRACKING_ON_VARIANTS_INHERIT',
                    $error->count,
                ),
                InventoryTrackingException::TARGET => $this->targetRefusals(
                    problems: [['location_id' => (int) $error->locationId, 'code' => (string) $error->targetCode]],
                )[0] ?? ErrorText::of($error),
                default => ErrorText::of($error),
            };
        }

        if ($error instanceof InventoryProjectionMismatchException) {
            return Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE');
        }

        if ($error instanceof InventoryIntegrityException) {
            return $error->operatorMessage();
        }

        if ($error instanceof InventoryReservedFloorException) {
            return htmlspecialchars(string: $error->operatorMessage(), flags: ENT_QUOTES, encoding: 'UTF-8');
        }

        return ErrorText::of($error);
    }

    /**
     * Whether the product's stock figures agree with its stock records.
     *
     * @param int $itemId The product.
     *
     *
     * @since  2.0.0
     */
    private function projectionsAgree(int $itemId): bool
    {
        try {
            (new InventoryService())->assertProjectionsAgree(itemId: $itemId);
        } catch (InventoryProjectionMismatchException) {
            return false;
        }

        return true;
    }

    /**
     * The posted price rows a save refuses, each named by its row: a price or custom discount the DECIMAL(24,8)
     * columns cannot store (not a number, more than eight decimals, or more than sixteen digits before the point), a
     * custom discount on the price that is above the price, a price that would go below zero (PriceFloor: a price or a
     * sale below zero, a variant's decrease by more than 100% or by more than the product's lowest price, an amount
     * written with a sign), and a period whose end is not after its start.
     *
     * @param array $rows jform[prices] as the item screen's pre-save hook hands them, or the REST API's rows: the
     *                    dates as stored, UTC text.
     * @param array{net: string, final: string}|null $lowest The product's lowest price (PriceFloor::lowestOf()), for a
     *                                                       variant's rows, each judged on its own base; null
     *                                                       judges no decrease by an amount.
     *
     * @return string[] One refusal per figure, sale or period refused.
     *
     * @since  3.0.0
     */
    public static function priceRefusals(array $rows, ?array $lowest = null): array
    {
        $refusals = [];
        $position = 0;
        $shown = static fn (mixed $typed): string => htmlspecialchars(\is_scalar($typed) ? (string) $typed : '', ENT_QUOTES, 'UTF-8');

        foreach ($rows as $row) {
            $position++;
            $row = \is_array($row) ? $row : [];
            $figures = [];

            foreach (['value', 'override_value'] as $column) {
                $typed = $row[$column] ?? null;

                try {
                    $figures[$column] = StoredDecimal::ofTyped($typed);
                } catch (InvalidArgumentException) {
                    $refusals[] = Text::sprintf('COM_ALFA_ITEM_PRICE_INVALID', $position, $shown($typed));
                }
            }

            // A custom discount on the price is a lower price, so a sale above the price is refused. A pinned final
            // price is judged on its own, and an adjust row (the variant window's, or the REST API's mode) carries no sale.
            $mode = ($row['_mode'] ?? $row['mode'] ?? 'price') === 'adjust' ? 'adjust' : 'price';
            $pins = \in_array($row['override_type'] ?? '', ['start', 'final'], true) ? $row['override_type'] : 'start';

            if (
                $mode === 'price' && $pins === 'start' && isset($figures['value'], $figures['override_value'])
                && ExactAmount::of($figures['override_value'])->compare(ExactAmount::of($figures['value'])) > 0
            ) {
                $refusals[] = Text::sprintf('COM_ALFA_PRICES_SALE_ABOVE_BASE', $position, $shown($row['override_value']), $shown($row['value']));
            }

            // A price comes down to zero, never below.
            if ($mode === 'price') {
                foreach (['value' => 'COM_ALFA_PRICES_VALUE_BELOW_ZERO', 'override_value' => 'COM_ALFA_PRICES_SALE_BELOW_ZERO'] as $column => $key) {
                    if (isset($figures[$column]) && PriceFloor::belowZero(figure: $figures[$column])) {
                        $refusals[] = Text::sprintf($key, $position, $shown($row[$column]));
                    }
                }
            } elseif (isset($figures['value'])) {
                // The base the change is taken off: the net price, or the final price with the product's tax.
                $target = (string) ($row['adjust_target'] ?? $row['override_type'] ?? 'start') === 'final' ? 'final' : 'start';
                $refusal = PriceFloor::changeRefusal(operation: \is_string($row['operation'] ?? null) ? $row['operation'] : null, figure: $figures['value'], lowest: $lowest, target: $target);

                if ($refusal !== null) {
                    $refusals[] = match ($refusal) {
                        PriceFloor::PERCENT => Text::sprintf('COM_ALFA_PRICES_ADJUST_PERCENT_RANGE', $position, $shown($row['value'])),
                        PriceFloor::AMOUNT => Text::sprintf('COM_ALFA_PRICES_ADJUST_BELOW_ZERO', $position, $shown($row['value']), $shown(PriceFloor::shownLowest(lowest: (array) $lowest, target: $target))),
                        default => Text::sprintf('COM_ALFA_PRICES_ADJUST_SIGNED', $position, $shown($row['value'])),
                    };
                }
            }

            if (!PublishPeriod::endsAfterStart(start: $row['publish_up'] ?? null, end: $row['publish_down'] ?? null)) {
                $refusals[] = Text::sprintf('COM_ALFA_PRICES_PERIOD_END_BEFORE_START', $position);
            }
        }

        return $refusals;
    }

    /**
     * Refuse a save before anything is written.
     *
     * The refusals are reported once, through the model error: the edit form's
     * controller shows it as the reason the save failed, and the API answers
     * with it.
     *
     * @param list<string> $messages The refusals.
     * @param string $pointer The field they refuse, as a JSON pointer into the write's body
     *                        ({@see self::refuseField()}); '' for a failure that is no field's.
     *
     * @return bool Always false.
     *
     * @since  2.0.0
     */
    private function refuseSave(array $messages, string $pointer = ''): bool
    {
        if ($pointer === '') {
            $this->setError(error: implode(' ', $messages));

            return false;
        }

        return $this->refuseField(pointer: $pointer, sentence: implode(' ', $messages));
    }

    /**
     * The stored stock figure of a product.
     *
     * @param int $itemId The product.
     *
     * @return float|null Null when the product has no figure (or does not exist).
     *
     * @since  2.0.0
     */
    private function storedStockFigure(int $itemId): ?float
    {
        $db = $this->getDatabase();
        $stock = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('stock'))
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' = ' . $itemId),
        )->loadResult();

        return $stock === null ? null : (float) $stock;
    }

    /**
     * Why a changed figure could not be applied to a product's own stock unit.
     *
     * @param int $itemId The product.
     *
     * @return string The reason as a clause for COM_ALFA_ITEM_SAVED_STOCK_REFUSED.
     *
     * @since  2.0.0
     */
    private function unappliedStockReason(int $itemId): string
    {
        $db = $this->getDatabase();

        $exists = (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_items'))
                ->where($db->quoteName('id') . ' = ' . $itemId),
        )->loadResult() > 0;

        if (!$exists) {
            return Text::_('COM_ALFA_COMBI_STOCK_REASON_GONE');
        }

        // Archived combinations are kept only for order history and hold none of
        // the product's stock.
        $bearsCombinations = (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_item_combinations'))
                ->where($db->quoteName('item_id') . ' = ' . $itemId)
                ->where(CombinationState::currentSql(column: $db->quoteName('state'))),
        )->loadResult() > 0;

        return Text::_($bearsCombinations ? 'COM_ALFA_ITEM_STOCK_REASON_VARIANTS_OWN' : 'COM_ALFA_COMBI_STOCK_REASON_UNTRACKED');
    }

    /**
     * The refusal of a product delete, archive or restore while the product still
     * holds stock or claims: the stock sentence when a blocked unit holds a stock
     * claim (a record not at zero, reserved quantity, an open reservation or a
     * pending stock effect), followed by the open order lines still to be
     * fulfilled from it when there are any. A product held only by such order
     * lines reads the order-line sentence alone.
     *
     * The order-line sentence names the product and its variants as typed in the
     * back office, so it is escaped here, once, for the screen that shows it.
     *
     * @param string $key The stock sentence: COM_ALFA_ITEM_DELETE_STOCK_HELD,
     *                    COM_ALFA_ITEM_ARCHIVE_STOCK_HELD or
     *                    COM_ALFA_ITEM_RESTORE_STOCK_HELD (product id, stock records
     *                    not at zero, reserved quantity, open reservations, pending
     *                    stock effects).
     * @param int $itemId The product.
     * @param array $blockers What InventoryService::retirementBlockers() reports for it:
     *                        one entry per blocked stock unit.
     *
     *
     * @since  2.0.0
     */
    private function stockHeldMessage(string $key, int $itemId, array $blockers): string
    {
        $stockClaim = false;

        foreach ($blockers as $blocker) {
            if ((int) ($blocker['rows_not_zero'] ?? 0) > 0
                || (float) ($blocker['reserved'] ?? 0) > InventoryAvailabilityService::QUANTITY_TOLERANCE
                || (int) ($blocker['active_reservations'] ?? 0) > 0
                || (int) ($blocker['pending_effects'] ?? 0) > 0
            ) {
                $stockClaim = true;

                break;
            }
        }

        $openLines = InventoryUnitRetirementException::openLinesText(itemId: $itemId, blockers: $blockers);
        $sentences = [];

        if ($stockClaim || $openLines === null) {
            $sentences[] = Text::sprintf(
                $key,
                $itemId,
                (int) array_sum(array_column($blockers, 'rows_not_zero')),
                InventoryAvailabilityService::formatQuantity(value: (float) array_sum(array_column($blockers, 'reserved'))),
                (int) array_sum(array_column($blockers, 'active_reservations')),
                (int) array_sum(array_column($blockers, 'pending_effects')),
            );
        }

        if ($openLines !== null) {
            $sentences[] = htmlspecialchars(string: $openLines, flags: ENT_QUOTES, encoding: 'UTF-8');
        }

        return implode(' ', $sentences);
    }

    /**
     * The order lines sold as a product or as any of its combinations, in every
     * order, trashed orders included.
     *
     * Their fulfilment, cancellation and returns act on the product's stock
     * identity, so while any exists the product is archived, never deleted.
     *
     * @param int $itemId The product.
     * @param bool $lock Count under a shared lock on the product's range of the
     *                   order-line index (inside a transaction), so no order line
     *                   naming the product can be added until the transaction ends.
     *
     *
     * @since  2.0.0
     */
    private function orderHistoryLineCount(int $itemId, bool $lock): int
    {
        $db = $this->getDatabase();
        $query = $db->getQuery(true)
            ->select('COUNT(*)')
            ->from($db->quoteName('#__alfa_order_items'))
            ->where($db->quoteName('id_item') . ' = ' . $itemId);

        return (int) $db->setQuery(
            query: $lock ? ((string) $query . ' LOCK IN SHARE MODE') : $query,
        )->loadResult();
    }

    /**
     * Refuse a delete by the item rule that stops it: the refusal is a DeleteRefusedException, as the category,
     * payment method and currency models refuse theirs, so the back office prints the same sentence as before and the
     * REST delete answers 409 with it. Before, the sentence was a plain error, which the REST delete answered as a
     * server fault (500).
     *
     * The exception's message is safe to print as HTML (the back office prints it so) and its plain sentence is what the
     * REST delete answers: a sentence of plain text, which can carry a product's name, is escaped for the message; one
     * already escaped for the screen (the stock held message, the archive's refusal) is unescaped for the plain text.
     *
     * @param string $sentence The refusal.
     * @param bool $escaped Whether the sentence is already escaped for HTML.
     *
     * @since  3.0.0
     */
    private function refuseDelete(string $sentence, bool $escaped = false): void
    {
        $this->setError($escaped
            ? new DeleteRefusedException($sentence, html_entity_decode($sentence, ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            : new DeleteRefusedException(htmlspecialchars($sentence, ENT_QUOTES, 'UTF-8'), $sentence));
    }

    /**
     * A product's name in the staff member's language, for a refusal that names it; its number when it has none.
     * The one rule for naming a product to staff: the item's own refusals, the Related tab's refusals and the title of
     * its product picker.
     *
     * @param int $itemId The product.
     *
     * @since  2.2.0
     */
    public static function nameForStaff(int $itemId): string
    {
        $name = (string) MultilingualHelper::getTranslatedValue(id: $itemId, tableName: '#__alfa_items', primaryColumnName: 'id_item', field: 'name');

        return $name !== '' ? $name : '#' . $itemId;
    }

    /**
     * Method to delete one or more records.
     *
     * Every product the request names leaves the active catalogue only while it
     * holds no stock: every stock record of the product and of its combinations
     * at zero, nothing reserved, no open reservation, no pending stock effect, no
     * open order line still to be fulfilled from it, and stock figures that agree
     * with the stock records. Otherwise the whole request is refused before
     * anything is written. Neither path writes stock off; the operator brings the
     * stock to zero first through the inventory workflows.
     *
     * A product that order lines were sold as (or as one of its combinations), in
     * any order, is then archived instead of deleted: those orders are still
     * fulfilled, cancelled and returned against its stock identity. It is archived
     * through publish(), keeps its rows, combinations and stock records, leaves
     * the live carts, and is named in one warning; it is not in $pks afterwards.
     *
     * The other products are deleted: their zero stock records and finished
     * reservations are retired by the inventory service in the same transaction
     * as the product rows, with no movement.
     *
     * The archive is committed on its own, before that transaction starts, and
     * stands when the delete of the other products is then refused: the request
     * reports the failure while its warnings name the archived products. A
     * product sold after the pre-check is never deleted: the delete rolls back,
     * the error says the product was sold meanwhile, and a repeated request
     * archives it.
     *
     * The price index rows go with the product: the FK ON DELETE CASCADE handles
     * hard deletes, and the explicit projection call is the safety net for
     * soft-delete scenarios. Projection failures are logged, never fatal.
     *
     * @param array $pks An array of item primary keys to delete; on success, the
     *                   products that were deleted.
     *
     * @return bool True on success.
     *
     * @since  1.0.0
     */
    public function delete(&$pks)
    {
        $pks = array_map('intval', (array) $pks);
        sort($pks);
        $db = $this->alfaDriver();

        // Permission first: a refused user never reaches the stock checks.
        if (!$this->canDelete((object) [])) {
            $this->setError(Text::_('JLIB_APPLICATION_ERROR_DELETE_NOT_PERMITTED'));
            $pks = [];

            return false;
        }

        $service = new InventoryService();

        // PRE-CHECK, read-only, before anything is written: a product still
        // holding stock or claims, or whose figures disagree with its stock
        // records, refuses the whole request, whether it would be deleted or
        // archived. Only products that still exist are removed, so only they are
        // judged.
        $existing = $pks === [] ? [] : array_map('intval', $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__alfa_items'))
                ->whereIn($db->quoteName('id'), $pks)
                ->order($db->quoteName('id')),
        )->loadColumn() ?: []);

        foreach ($existing as $pk) {
            $blockers = $service->retirementBlockers(itemId: $pk, combinationIds: null);

            if ($blockers !== []) {
                $this->refuseDelete(sentence: $this->stockHeldMessage(
                    key:      'COM_ALFA_ITEM_DELETE_STOCK_HELD',
                    itemId:   $pk,
                    blockers: $blockers,
                ), escaped: true);

                return false;
            }

            if (!$this->projectionsAgree(itemId: $pk)) {
                $this->refuseDelete(sentence: Text::_('COM_ALFA_INVENTORY_FIGURES_DISAGREE'));

                return false;
            }
        }

        // A PRODUCT WITH ORDER HISTORY IS ARCHIVED, NOT DELETED, and only the
        // other products go on to the delete below. The archive runs through
        // publish(), so the inventory service judges each product again under its
        // own locks.
        $orderHistory = [];

        foreach ($existing as $pk) {
            $orderLines = $this->orderHistoryLineCount(itemId: $pk, lock: false);

            if ($orderLines > 0) {
                $orderHistory[$pk] = $orderLines;
            }
        }

        if ($orderHistory !== []) {
            $archive = array_keys($orderHistory);

            // The archive's refusal (stock that arrived, or figures that diverged, after the read-only check above) is
            // a refusal of the delete, answered 409 over the REST API with its sentence, as every other delete refusal.
            if (!$this->publish(pks: $archive, value: CombinationState::ARCHIVED, queueRefusal: false)) {
                $this->refuseDelete(sentence: (string) ($this->getError() ?: Text::_('JLIB_APPLICATION_ERROR_DELETE')), escaped: true);

                return false;
            }

            foreach ($orderHistory as $itemId => $orderLines) {
                Factory::getApplication()->enqueueMessage(
                    msg:  Text::sprintf('COM_ALFA_ITEM_ARCHIVED_ORDER_HISTORY', $itemId, $orderLines),
                    type: 'warning',
                );
            }

            $existing = array_values(array_diff($existing, array_keys($orderHistory)));

            // Every product that still exists was archived: none is deleted.
            if ($existing === []) {
                $pks = [];

                return true;
            }
        }

        // Capture child identities BEFORE the rows vanish: only the combinations
        // of the products deleted below. An archived product keeps its
        // combinations, and a combination row whose product is already gone
        // stays: either can still be the stock identity of order lines sold as it.
        $comboIds = $existing === [] ? [] : array_map('intval', $db->setQuery(
            query: $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__alfa_item_combinations'))
                ->whereIn(keyName: $db->quoteName('item_id'), keyValues: $existing),
        )->loadColumn() ?: []);

        // THE ITEM IDS AS REQUESTED, kept before the parent gets them.
        //
        // parent::delete() takes $pks by reference and unsets any row its
        // canDelete() check refuses, so by the time the cart cascade runs the
        // array no longer describes what was asked for. The cascade has always
        // operated on the REQUESTED set, and that is preserved here verbatim;
        // see the note on the cascade itself for the consequence.
        $requestedItemIds = array_map('intval', (array) $pks);

        $downloadRows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['storage_disk', 'storage_key']))
                ->from($db->quoteName('#__alfa_item_downloads'))
                ->whereIn($db->quoteName('item_id'), $pks),
        )->loadObjectList() ?: [];

        // RETIRE THE UNITS, THEN DELETE: BOTH IN ONE TRANSACTION, per product in
        // ascending id order. After locking each product's stock records, the
        // order history is counted again under a shared lock that keeps new order
        // lines naming the product out until the transaction ends. The inventory
        // service then re-checks under its lock that every stock record is at zero
        // and nothing is reserved or pending, and removes the zero records and the
        // finished reservations with one 'retire' operation and no movement. If a
        // product gained an order line or stock since the pre-check, or the parent
        // refuses, everything rolls back and the products survive untouched: a
        // product sold in the meantime is never deleted.
        //
        // The parent stops at the first id it cannot load and still reports
        // success, so it is given only the products that exist; a request naming
        // none of them still reaches it and is answered as not found. Every
        // product retired here must be gone when the parent returns, or nothing
        // is kept.
        $deletePks = $existing === [] ? $pks : $existing;

        // Every delete veto, Alfa's and Joomla's, before the transaction and its locks: no plugin code
        // runs under them.
        if (!$this->alfaAskBeforeDelete(pks: (array) $deletePks)) {
            return false;
        }

        // EACH PRODUCT'S REBUILD LOCK FIRST, the one a save takes before its mark, ascending and
        // with its wait, then the transaction, and the locks given back only once the transaction and what follows it
        // have ended: a rebuild or a save of a product being deleted waits for the delete and then finds the product
        // gone, at any isolation level. A lock not granted in its wait refuses the delete before anything is touched.
        $itemLock = new IndexRebuildLock();
        $lockStatus = $existing === [] ? [] : $itemLock->acquire(itemIds: $existing);
        $locked = array_keys($lockStatus, IndexRebuildLock::GRANTED, true);
        $busy = array_values(array_diff(array_keys($lockStatus), $locked));

        if ($busy !== []) {
            $itemLock->release(itemIds: $locked);
            $this->refuseDelete(sentence: Text::sprintf('COM_ALFA_ITEM_DELETE_BUSY', self::nameForStaff(itemId: (int) $busy[0]), (int) $busy[0]));

            return false;
        }

        $busyRemoval = null;

        try {
            $db->transactionStart(true);

            try {
                // A discount whose last named product is in the set would reach every product its other parts take
                // in: the delete is refused, naming the rules.
                RuleScopeGuard::assertScopesSurvive(db: $db, axis: RuleScopeGuard::AXIS_ITEM, ids: $existing);

                foreach ($existing as $pk) {
                    $service->lockItemStock(itemId: $pk);

                    if ($this->orderHistoryLineCount(itemId: $pk, lock: true) > 0) {
                        $refusal = Text::sprintf('COM_ALFA_ITEM_DELETE_SOLD_MEANWHILE', $pk);

                        // Every close of this level discards what was deferred inside it.
                        TransactionState::rollBackLevel(db: $db, failure: new RuntimeException($refusal));
                        $this->refuseDelete(sentence: $refusal);

                        return false;
                    }

                    $service->retireUnits(
                        itemId:         $pk,
                        combinationIds: null,
                        sourceType:     'catalog_edit',
                        sourceId:       $pk,
                        context:        InventoryContext::ambient(),
                    );
                }

                // THE PRICE INDEX ROWS GO THROUGH ITS WRITER, BEFORE THE PRODUCT ROWS: the foreign key
                // would otherwise take them with the product, and nothing would announce them. Inside this transaction, so
                // the event follows its commit and a delete rolled back announces nothing.
                // Its failure fails the delete: nothing is removed behind the event's back.
                if ($existing !== []) {
                    try {
                        (new PriceIndexSyncService())->deleteForItems(
                            itemIds: $existing,
                            cause: PricesChangedEvent::CAUSE_ITEM,
                            causeId: \count($existing) === 1 ? (int) $existing[0] : 0,
                        );
                    } catch (Throwable $removal) {
                        // A lock wait that timed out (1205) or a deadlock (1213) is the products being written right
                        // now: rolled back below and said in plain words. Anything else is rolled back and thrown.
                        if (\in_array(MysqlError::number(error: $removal), [1205, 1213], true)) {
                            $busyRemoval = $removal;
                        }

                        throw $removal;
                    }
                }

                // On success $deletePks holds exactly the rows that were removed
                // (uncanDeletable ones are unset by the parent).
                $this->alfaDeleteAsked = true;
                $result = parent::delete(pks: $deletePks);

                if (!$result) {
                    TransactionState::rollBackLevel(db: $db, failure: new RuntimeException('The products were not deleted.'));
                    $pks = $deletePks;

                    return false;
                }

                $surviving = $existing === [] ? 0 : (int) $db->setQuery(
                    $db->getQuery(true)
                        ->select('COUNT(*)')
                        ->from($db->quoteName('#__alfa_items'))
                        ->whereIn($db->quoteName('id'), $existing),
                )->loadResult();

                if ($surviving > 0) {
                    TransactionState::rollBackLevel(db: $db, failure: new RuntimeException(Text::_('JLIB_APPLICATION_ERROR_DELETE')));
                    $this->setError(error: Text::_('JLIB_APPLICATION_ERROR_DELETE'));

                    return false;
                }

                $pks = $deletePks;

                // The combination rows and their value links go with the product.
                if ($comboIds !== []) {
                    $db->setQuery(
                        $db->getQuery(true)
                            ->delete($db->quoteName('#__alfa_item_combination_values'))
                            ->whereIn($db->quoteName('combination_id'), $comboIds),
                    )->execute();

                    $db->setQuery(
                        $db->getQuery(true)
                            ->delete($db->quoteName('#__alfa_item_combinations'))
                            ->whereIn($db->quoteName('id'), $comboIds),
                    )->execute();
                }

                // Their SKUs are free again.
                SkuIndex::forget(itemIds: array_map('intval', $deletePks));

                TransactionState::commitLevel(db: $db);
            } catch (ScopeDeleteRefusedException $refused) {
                TransactionState::rollBackLevel(db: $db, failure: $refused);
                $this->refuseDelete(sentence: $refused->getMessage(), escaped: true);

                return false;
            } catch (InventoryUnitRetirementException $retirement) {
                TransactionState::rollBackLevel(db: $db, failure: $retirement);

                $this->refuseDelete(sentence: $this->stockHeldMessage(
                    key:      'COM_ALFA_ITEM_DELETE_STOCK_HELD',
                    itemId:   $retirement->itemId,
                    blockers: $retirement->blockers,
                ), escaped: true);

                return false;
            } catch (Throwable $e) {
                // After a deadlock in the retirement the whole transaction is gone,
                // on the server and in the driver's count.
                TransactionState::rollBackLevel(db: $db, failure: $e);

                // The removal met another writer: nothing was deleted, and the merchant is told so.
                if ($e === $busyRemoval) {
                    Log::add('Item delete: the price index rows of item(s) ' . implode(', ', $existing) . ' could not be removed, nothing was deleted: ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
                    $this->refuseDelete(sentence: Text::sprintf('COM_ALFA_ITEM_DELETE_BUSY', self::nameForStaff(itemId: (int) $existing[0]), (int) $existing[0]));

                    return false;
                }

                throw $e;
            }

            // A deleted product has no figures left to repair.
            foreach ($pks as $pk) {
                InventoryIntegrityNotice::clear(itemId: (int) $pk);
            }

            // The combinations' media, field configs and translations.
            if ($comboIds !== []) {
                MediaHelper::deleteMediaForItems(itemIds: $comboIds, origin: 'combination');
                FieldParams::deleteForVariants(scope: FieldParams::SCOPE_COMBINATION, scopeIds: $comboIds);
                MultilingualHelper::deleteMultilingualData(
                    ids:               $comboIds,
                    primaryColumnName: 'id_item_combination',
                    tableName:         '#__alfa_item_combinations',
                );
            }

            // Catalog children and pivots keyed by the item.
            foreach ([
                '#__alfa_items_prices' => 'item_id',
                '#__alfa_item_option_values' => 'item_id',
                '#__alfa_item_info_values' => 'item_id',
                '#__alfa_item_downloads' => 'item_id',
                '#__alfa_items_categories' => 'item_id',
                '#__alfa_items_manufacturers' => 'item_id',
                '#__alfa_items_usergroups' => 'item_id',
                '#__alfa_items_users' => 'item_id',
                '#__alfa_discount_items' => 'item_id',
                '#__alfa_discount_excluded_items' => 'item_id',
                '#__alfa_tax_items' => 'item_id',
                ItemLabels::TABLE => 'item_id',
                StockAlerts::TABLE => 'id_item',
            ] as $table => $column) {
                $db->setQuery(
                    $db->getQuery(true)
                        ->delete($db->quoteName($table))
                        ->whereIn($db->quoteName($column), $pks),
                )->execute();
            }

            // The products' own shipping and payment lists, their variants' included.
            ItemMethods::deleteFor(db: $db, itemIds: $pks);

            // The related products, on both sides: the links the deleted products hold and the links other
            // products hold to them. One statement of its own: the list above maps each table to one column.
            RelatedItems::deleteFor(db: $db, itemIds: $pks);

            // The products' own page sections, with their texts.
            ItemSections::deleteFor(db: $db, itemIds: $pks);

            // LIVE CART LINES HOLDING THE ITEM, and the clocks of the carts that
            // lose one. Cart storage is owned by CartRepository; this model states
            // the intent and the repository knows that a line takes its field rows
            // with it and that a changed cart must be stamped.
            //
            // POSITION IS DELIBERATE. This runs AFTER the item transaction has
            // committed, exactly where it ran before. The repository is
            // savepoint-aware, which would make it safe to run inside that
            // transaction, but moving it there would change when a cart is emptied
            // relative to the item disappearing: a separate decision, not a
            // side effect of extraction.
            //
            // The set is the REQUESTED item ids, not the surviving $pks, which is
            // what the pre-captured line ids described before. That preserves
            // today's behaviour including its edge: an item the parent refused to
            // delete still loses its cart lines.
            (new CartRepository($db))->removeLinesForItems($requestedItemIds);

            // Storage objects: GC only when nothing references the key
            // (sold entitlement snapshots keep their objects alive).
            foreach ($downloadRows as $downloadRow) {
                Storage::deleteIfOrphaned(disk: $downloadRow->storage_disk, key: $downloadRow->storage_key);
            }

            // Remove the items' projection rows in one fan-out. FK CASCADE already
            // handles hard deletes; this is the safety net for soft-delete / trash.
            (new ProjectionManager())->deleteForItems(itemIds: $pks);

            // MULTILINGUAL: remove the per-language rows for the deleted items.
            MultilingualHelper::deleteMultilingualData(
                ids:               $pks,
                primaryColumnName: 'id_item',
                tableName:         '#__alfa_items',
            );

            // Remove the items' media (rows; files when media_full_deletion is on).
            MediaHelper::deleteMediaForItems($pks, 'item');

            // Remove the items' field plugin configs (item-level + variant rows).
            FieldParams::deleteForItems(itemIds: $pks);

            // The membership changed, so the cached trees are wrong
            //
            // CategoryHelper caches category trees AND their product counts
            // persistently, with a hard-coded one-year lifetime and caching forced
            // on regardless of the site's global setting. save() and
            // batchCategory() already clear it when they change which items belong
            // where; publishing, unpublishing, trashing, archiving and deleting
            // change which items COUNT as members, which is the same fact from the
            // tree's point of view.
            //
            // Cleared unconditionally rather than only for items that have
            // categories: clearCache() cleans the whole group in one call whatever
            // id it is given, over-invalidating is harmless, and under-invalidating
            // keeps a trashed or deleted product counted.
            CategoryHelper::clearCache();

            return true;
        } finally {
            $itemLock->release(itemIds: $locked);
        }
    }

    /**
     * Load all price rows for an item from #__alfa_items_prices.
     *
     * @param int $id The item id.
     *
     * @return array An array of price rows (associative), empty if id is invalid.
     *
     * @since  1.0.0
     */
    public function getPrices($id)
    {
        $id = intval($id);
        if ($id <= 0) {
            return [];
        }

        // Get the database object
        $db = $this->getDatabase();

        // Build the query to select all relevant fields. ITEM-LEVEL rows only:
        // combination price rows share this item_id but belong to the
        // combinations editor; without the filter they'd surface in the item's
        // own price editor (and get duplicated as item-level rows on save).
        $query = $db->getQuery(true);
        $query
            ->select('*')
            ->from($db->quoteName('#__alfa_items_prices'))
            ->where($db->quoteName('item_id') . ' = :itemId')
            ->where($db->quoteName('combination_id') . ' IS NULL')
            ->bind(':itemId', $id, ParameterType::INTEGER);

        // Execute the query
        $db->setQuery($query);

        // Return the result as an associative array
        return $db->loadAssocList();
    }

    /**
     * Synchronise an item's price rows in #__alfa_items_prices: delete rows no
     * longer present in $prices, update existing rows (nulls included so
     * nullable fields can be cleared), and insert any new rows.
     *
     * @param int $productId The item id the prices belong to.
     * @param array $prices The incoming price rows.
     *
     * @return bool True on success, false if input is invalid.
     *
     * @since  1.0.0
     */
    public function setPrices($productId, $prices)
    {
        if (!is_array($prices) || $productId <= 0) {
            return false;
        }

        // The rows change here: the pricing of this process reads them again.
        PriceDataLoader::forgetLoaded();
        $db = $this->getDatabase();

        // Get the existing ITEM-LEVEL price IDs for the product. The
        // combination_id IS NULL filter is critical: combination price rows
        // share this item_id but are owned by the combinations editor; without
        // it, every item save would delete them (they never appear in the
        // item-level jform[prices] payload).
        $query = $db->getQuery(true);
        $query->select('id')
            ->from('#__alfa_items_prices')
            ->where('item_id = ' . intval($productId))
            ->where($db->quoteName('combination_id') . ' IS NULL');
        $db->setQuery($query);
        $existingPriceIds = $db->loadColumn();  // Array of existing price IDs

        // Extract incoming IDs from the $prices array
        $incomingIds = [];
        foreach ($prices as $price) {
            if (isset($price['id']) && intval($price['id']) > 0) {//not those except new with id 0
                $incomingIds[] = intval($price['id']);
            }
        }

        // Find differences
        $idsToDelete = array_diff($existingPriceIds, $incomingIds);

        //  Delete records that are no longer present in incoming prices array
        if (!empty($idsToDelete)) {
            $query = $db->getQuery(true);
            $query->delete('#__alfa_items_prices')->whereIn('id', $idsToDelete);
            $db->setQuery($query);
            $db->execute();
        }

        foreach ($prices as $price) {
            $priceObject = new stdClass();
            $priceObject->id = isset($price['id']) ? intval($price['id']) : 0;
            $priceObject->item_id = $productId;
            // Exact decimal text for the DECIMAL(24,8) columns: the typed figure on its digits, never
            // through a float; a value that is not a number, or is finer or larger than the column holds, is refused.
            $priceObject->value = StoredDecimal::ofTyped($price['value'] ?? null) ?? StoredDecimal::of(ExactAmount::of('0'));
            $priceObject->override_value = StoredDecimal::ofTyped($price['override_value'] ?? null);
            $priceObject->override_type = in_array($price['override_type'] ?? '', ['start', 'final'], true) ? $price['override_type'] : 'start';
            // The form posts a row's state as price_status; the REST API and a stored row read back carry it as state.
            $priceObject->state = ((string) ($price['price_status'] ?? $price['state'] ?? '1') === '1') ? 1 : 0;
            $priceObject->country_id = isset($price['country_id']) ? intval($price['country_id']) : 0;
            $priceObject->usergroup_id = isset($price['usergroup_id']) ? intval($price['usergroup_id']) : 0;
            $priceObject->user_id = isset($price['user_id']) ? intval($price['user_id']) : 0;
            $priceObject->currency_id = isset($price['currency_id']) ? intval($price['currency_id']) : 0;
            $priceObject->publish_up = !empty($price['publish_up']) ? Factory::getDate($price['publish_up'])->toSql() : null;
            $priceObject->publish_down = !empty($price['publish_down']) ? Factory::getDate($price['publish_down'])->toSql() : null;
            $priceObject->quantity_start = !empty($price['quantity_start']) ? intval($price['quantity_start']) : null;
            $priceObject->quantity_end = !empty($price['quantity_end']) ? intval($price['quantity_end']) : null;

            $query = $db->getQuery(true);

            if ($priceObject->id > 0 && in_array($priceObject->id, $existingPriceIds)) {
                // Update existing price row.
                // $updateNulls = true so nullable fields (like publish_down,
                // quantity_end) can be explicitly cleared back to NULL.
                $updateNulls = true;
                $db->updateObject('#__alfa_items_prices', $priceObject, 'id', $updateNulls);
            } else {
                // Insert new price (unset ID to let DB auto-increment)
                unset($priceObject->id);
                $db->insertObject('#__alfa_items_prices', $priceObject);
            }
        }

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
        $user = $this->getCurrentUser();

        // The quantity rules are exact decimals: an empty or zero minimum is 1, an
        // empty step is 1 and an empty or zero maximum is no limit. Any other value
        // is written as it stands: save() refused every value the quantity rules
        // do not allow before the row was bound.
        $blank = static fn (mixed $value): bool => $value === null || (\is_string($value) && trim($value) === '');
        $blankOrZero = static function (mixed $value) use ($blank): bool {
            if ($blank(value: $value)) {
                return true;
            }

            $parsed = QuantityDecimal::parse(value: $value);

            return $parsed !== null && QuantityDecimal::isZero(a: $parsed);
        };

        if ($blankOrZero(value: $table->quantity_min)) {
            $table->quantity_min = QuantityDecimal::canonical(value: 1);
        }

        if ($blank(value: $table->quantity_step)) {
            $table->quantity_step = QuantityDecimal::canonical(value: 1);
        }

        if ($blankOrZero(value: $table->quantity_max)) {
            $table->quantity_max = null;
        }

        if (empty($table->stock_low) || $table->stock_low <= 0) {
            $table->stock_low = null;
        }

        // The New label's choice: as the shop (NULL, the form's empty choice), always or never.
        $table->{ItemLabels::NEW_COLUMN} = ItemLabels::newChoice($table->{ItemLabels::NEW_COLUMN} ?? null);

        // New until: the product's own date as the shop, or none (NULL) for the shop's days.
        if (empty($table->{NewProducts::UNTIL_COLUMN}) || (int) $table->{NewProducts::UNTIL_COLUMN} <= 0) {
            $table->{NewProducts::UNTIL_COLUMN} = null;
        }

        // Featured or not: a REST write of false or null is not featured, never an empty value the column refuses.
        $table->featured = (int) (bool) ($table->featured ?? 0);

        if ($table->id == 0 && empty($table->created_by)) {
            $table->created_by = $user->id;
        }

        // When the product was made (NewProducts counts from it): kept from its first save, never changed.
        if ($table->id == 0 && empty($table->created)) {
            $table->created = Factory::getDate()->toSql();
        }

        $table->modified = Factory::getDate()->toSql();
        $table->modified_by = $user->id;

        if (empty($table->publish_up)) {
            $table->publish_up = null;
        }

        if (empty($table->publish_down)) {
            $table->publish_down = null;
        }

        parent::prepareTable($table);
    }
}

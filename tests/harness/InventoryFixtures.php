<?php

/**
 * Disposable inventory fixtures: the one place a suite writes catalogue,
 * ledger and order rows directly.
 *
 * Every other stock figure a suite needs comes from the production kernel
 * (receive, adjust, reserve, archive), which this helper also fronts so its
 * commands carry the fixture source and the run token. A fixture order line
 * is placed through the kernel's placement record, as a real one is. What
 * the kernel refuses to create on purpose (a projection that disagrees with
 * its ledger, a stock row with no history, a dropped combination or product
 * row, a raw reservation, an order line sold on a stock identity the
 * catalogue no longer offers, a line placed before placement records
 * existed) is staged here, on rows this helper created or adopted and on
 * nothing else.
 *
 * LIFETIME. The constructor registers the teardown as a shutdown function
 * before any row exists and, where pcntl is available, on SIGTERM and SIGINT,
 * so a fatal, an exit or a stopped gate run still removes the fixtures.
 * teardown() is idempotent and id-scoped; residue() reports what is left and
 * is read after every transaction has closed. Only the process that built the
 * helper tears down: a forked worker inherits the shutdown function and the
 * signal handlers, and its exit must never remove the parent's fixtures. A
 * worker stopped by SIGTERM or SIGINT dies of the signal itself, without
 * PHP's shutdown.
 *
 * VISIBILITY. Fixture items are unpublished unless a suite says otherwise.
 * An enabled location, a published category, a claimable stock-effect
 * obligation or a fixture order out of the trash exists only inside the
 * helper's own transaction (begin()), because committed it would be live: an
 * enabled location takes part in every product's stock, a live drain would
 * claim the obligation, and an order out of the trash is listed in the back
 * office and counted as open, completed or cancelled. commit() refuses while
 * any of them remains. Committed storefront fixtures are restricted to the
 * Super Users group through restrictToGroup(). A fixture tax or catalogue
 * discount is published only once its scope to a fixture category exists,
 * so it prices that category's fixture products and nothing else; a fixture
 * coupon applies only to a cart that holds its code, which carries this
 * run's token. Both may be committed, for suites that place orders outside
 * the fixture transaction.
 *
 * OWNERSHIP. A recorded id counts as this run's row only while that row is
 * absent or still carries this run's marker (sku, title, reference, category
 * or field marker, or coupon code; a tax or discount while its category
 * scope names this run's categories and no other). A row that lost its
 * marker is never touched and is reported by residue() under "excluded", so
 * a leak cannot hide behind it.
 * Rows production code made with this run's markers (nextMarker() as a sku
 * or a location title, customerEmail() on an order, context() on a kernel
 * command) are this run's too, whether or not adopt() ran.
 *
 * TRANSACTIONS. The kernel nests in an outer transaction through savepoints.
 * A non-savepoint transaction started inside begin() commits it implicitly
 * and leaves the connection in autocommit. Every write that is safe only
 * inside begin(), and rollback() and commit(), detect that and refuse.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CommitmentRequest;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryCommands;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryContext;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryEffectOutbox;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;

\defined('_JEXEC') or die;

require_once __DIR__ . '/ShopChanges.php';

final class InventoryFixtures
{
    /**
     * Prefix of every fixture marker (sku, location title, order reference,
     * outbox claim token); the combination signature carries it lower-cased.
     *
     * @since  1.10.0
     */
    public const MARKER = 'INVFX';

    /**
     * Source type of the kernel commands this helper runs and of the raw
     * obligations it stages. Reserved to disposable rows.
     *
     * @since  1.10.0
     */
    public const SOURCE_TYPE = 'test_fixture';

    /**
     * Claim time of a staged obligation that must never be claimable nor
     * reported as stranded: later than any stale-claim cutoff.
     *
     * @since  1.10.0
     */
    public const NEVER_CLAIMABLE_AT = '2999-01-01 00:00:00';

    /** Stock projection columns: never given to item(), cloneItem() or combination(). */
    private const PROJECTION_COLUMNS = ['stock', 'available_quantity'];

    /** Outbox states a staged obligation may take. */
    private const OUTBOX_STATUSES = ['pending', 'claimed', 'applied', 'failed', 'refused'];

    /** Outbox states that are neither claimable nor stranded, so they may be committed. */
    private const OUTBOX_STATUSES_COMMITTABLE = ['claimed', 'refused'];

    /** Outbox states a drain claims; a 'claimed' row joins them once its claim is stale. */
    private const OUTBOX_STATUSES_CLAIMABLE = ['pending', 'failed'];

    /** Why a command is refused once the fixture transaction was ended underneath it. */
    private const ENDED_UNDERNEATH = 'InventoryFixtures: the fixture transaction was already ended (a non-savepoint transaction'
        . ' inside begin() commits it); its rows are committed and teardown() removes them.';

    /** Reservation states a raw reservation may take. */
    private const RESERVATION_STATES = ['active', 'fulfilled', 'released', 'expired', 'cancelled'];

    /** Operation source types whose source id is an item id. */
    private const ITEM_SOURCES = ['catalog_edit', 'inventory_repair', 'stock_writeoff'];

    /** Operation commands whose source id is always the item they changed. */
    private const ITEM_COMMANDS = ['unit_state', 'track_open', 'track_close'];

    /** Source types whose source id must name one of this run's orders. */
    private const ORDER_SOURCES = ['order', self::SOURCE_TYPE];

    /** Operation source types whose source id is an order line id (a recorded line resolution). */
    private const ORDER_LINE_SOURCES = ['order_item'];

    /** Outbox source type of an order's stock claim (one obligation per order). */
    private const ORDER_CLAIM_SOURCE = 'order_claim';

    /** Order status kinds orderStatusKind() picks from: kind => [is_cancelled, is_completed] (null = either). */
    private const ORDER_STATUS_KINDS = [
        'open'      => [0, 0],
        'completed' => [0, 1],
        'cancelled' => [1, null],
    ];

    /**
     * Catalogue tables keyed by the item id (table => column), removed with a
     * fixture item. Media rows are keyed by origin and handled apart.
     */
    private const ITEM_LINKED = [
        '#__alfa_items_prices'                  => 'item_id',
        '#__alfa_items_price_index'             => 'item_id',
        '#__alfa_item_field_value_index'        => 'item_id',
        '#__alfa_item_option_values'            => 'item_id',
        '#__alfa_item_info_values'              => 'item_id',
        '#__alfa_item_field_overrides'          => 'item_id',
        '#__alfa_item_combination_field_params' => 'item_id',
        '#__alfa_item_downloads'                => 'item_id',
        '#__alfa_items_categories'              => 'item_id',
        '#__alfa_items_manufacturers'           => 'item_id',
        '#__alfa_items_usergroups'              => 'item_id',
        '#__alfa_items_users'                   => 'item_id',
        '#__alfa_search_rebuild_items'          => 'item_id',
    ];

    /**
     * Order-keyed rows the teardown does not remove (table => [order column,
     * source type the row must carry, or null]): payments, shipments,
     * documents, credit and the like. An order holding any of them is not
     * adopted, and the teardown leaves it in place with its lines and reports it.
     */
    private const ORDER_DEPENDENTS = [
        '#__alfa_order_payments'               => ['id_order', null],
        '#__alfa_order_shipments'              => ['id_order', null],
        '#__alfa_order_shipment_items'         => ['id_order', null],
        '#__alfa_order_cart_rule'              => ['id_order', null],
        '#__alfa_order_contributions'          => ['id_order', null],
        '#__alfa_order_downloads'              => ['id_order', null],
        '#__alfa_payments_standard_logs'       => ['id_order', null],
        '#__alfa_payment_references'           => ['id_origin_order', null],
        '#__alfa_customer_credit_transactions' => ['source_id', 'order'],
        '#__alfa_documents'                    => ['id_order', null],
    ];

    /** Per-language tables (base table => primary column of its language tables). */
    private const LANGUAGE_TABLES = [
        '#__alfa_items'             => 'id_item',
        '#__alfa_item_combinations' => 'id_item_combination',
        '#__alfa_categories'        => 'id_category',
        '#__alfa_item_fields'       => 'id_item_field',
        '#__alfa_item_field_values' => 'id_item_field_value',
        '#__alfa_taxes'             => 'id_tax',
        '#__alfa_discounts'         => 'id_discount',
        '#__alfa_cart_rules'        => 'id_cart_rule',
    ];

    /**
     * Scope tables of a catalogue pricing rule (rule table => [rule column,
     * scope tables]). No row in a scope table means the rule applies to every
     * value of that dimension; the category table is the first.
     */
    private const RULE_SCOPES = [
        '#__alfa_taxes' => ['tax_id', [
            '#__alfa_tax_categories', '#__alfa_tax_manufacturers', '#__alfa_tax_places', '#__alfa_tax_usergroups', '#__alfa_tax_users',
        ]],
        '#__alfa_discounts' => ['discount_id', [
            '#__alfa_discount_categories', '#__alfa_discount_manufacturers', '#__alfa_discount_places',
            '#__alfa_discount_usergroups', '#__alfa_discount_users',
        ]],
    ];

    /** Tables keyed by a cart rule id, removed with a fixture coupon (conditions go through their groups). */
    private const COUPON_LINKED = ['#__alfa_cart_rule_groups', '#__alfa_cart_rules_users', '#__alfa_cart_rules_usergroups'];

    private readonly DatabaseInterface $db;

    private readonly string $token;

    /** The process that built the helper: the only one that tears down. */
    private readonly int $pid;

    private int $sequence = 0;

    private bool $inTransaction = false;

    private bool $torn = false;

    private bool $lateClearRegistered = false;

    /** @var array<int, string> Items this helper inserted: id => sku. */
    private array $items = [];

    /** @var array<int, string> Items adopted from code under test: id => sku. */
    private array $adoptedItems = [];

    /** @var array<int, int> Combinations inserted or adopted: id => item id. */
    private array $combinations = [];

    /** @var array<int, string> Categories: id => marker. */
    private array $categories = [];

    private int $defaultCategory = 0;

    private bool $defaultCategoryInTransaction = false;

    /** @var array<int, string> Item fields: id => the marker in its params. */
    private array $fields = [];

    /** @var array<int, int> Field values: id => field id. */
    private array $values = [];

    /** @var array<int, string> Locations: id => title. */
    private array $locations = [];

    /** @var array<int, string> Orders: id => reference. */
    private array $orders = [];

    /** @var array<int, int> Order lines: id => order id. */
    private array $orderLines = [];

    /** @var array<int, int> Outbox rows: id => order id. */
    private array $outbox = [];

    /** @var array<int, int> Taxes: id => the fixture category it is scoped to. */
    private array $taxes = [];

    /** @var array<int, int> Catalogue discounts: id => the fixture category it is scoped to. */
    private array $discounts = [];

    /** @var array<int, string> Coupons: id => code. */
    private array $coupons = [];

    /** @var array<string, true> Operation ids written for, or adopted by, this run. */
    private array $operationIds = [];

    /** @var array<int, true> Cart lines found holding fixture items. */
    private array $cartLines = [];

    /** @var array<string, int> Rows removed by the teardown in progress: table => count. */
    private array $removed = [];

    /** @var string[] Notification keys of the last teardown, cleared again at shutdown. */
    private array $lastNoticeKeys = [];

    /** @var string[]|null Real table names, read once per teardown or residue. */
    private ?array $tableList = null;

    /** @var array<string, string[]> Column names per table. */
    private array $columns = [];

    private ?int $superUserGroup = null;

    /** @var array|null This process's list of published plugins as it was before its allocation providers were taken out. */
    private static ?array $publishedWithProviders = null;

    /**
     * Take the shop's stock allocation providers out of this process, or put them back.
     *
     * The inventory service asks the enabled plugins of the alfa-inventory group where a
     * reservation lands, and keeps the shipped default allocation for a request no provider
     * answers. A suite whose arms assert where stock is reserved takes the providers out
     * before its first arm, so every reservation lands as the default allocation places it,
     * whatever the shop has enabled. Only this process's in-memory list of published plugins
     * changes: nothing is written, and the site, the plugin cache and every other process are
     * untouched. A forked child inherits the setting. An inventory service keeps the providers
     * it collected before the call, so an arm that runs with them builds its own service.
     *
     * @param bool $active False to take the providers out, true to put back what was taken out.
     *
     * @return string[] The provider plugins taken out or put back, as "alfa-inventory/<name>".
     *
     * @since  1.10.0
     */
    public static function allocationProviders(bool $active): array
    {
        $published = new \ReflectionProperty(class: PluginHelper::class, property: 'plugins');

        // The list is read from the database on its first use; it is read here if it was not yet.
        PluginHelper::getPlugin(type: 'alfa-inventory');
        $current = (array) $published->getValue();
        $names = static fn (array $plugins): array => array_values(array: array_map(
            callback: static fn (object $plugin): string => 'alfa-inventory/' . $plugin->name,
            array: array_filter(array: $plugins, callback: static fn (object $plugin): bool => $plugin->type === 'alfa-inventory'),
        ));

        if ($active) {
            if (self::$publishedWithProviders === null) {
                return [];
            }

            $published->setValue(objectOrValue: null, value: self::$publishedWithProviders);
            self::$publishedWithProviders = null;

            return $names(plugins: (array) $published->getValue());
        }

        $withheld = $names(plugins: $current);

        if ($withheld !== []) {
            self::$publishedWithProviders ??= $current;
            $published->setValue(
                objectOrValue: null,
                value: array_values(array: array_filter(array: $current, callback: static fn (object $plugin): bool => $plugin->type !== 'alfa-inventory')),
            );
        }

        return $withheld;
    }

    /**
     * @param DatabaseInterface $db    The site database driver the suite and the kernel share.
     * @param string            $token This run's token (4-32 letters or digits); every marker carries it.
     *
     * @throws \InvalidArgumentException When the token is not a plain alphanumeric string.
     *
     * @since  1.10.0
     */
    public function __construct(DatabaseInterface $db, string $token)
    {
        if (!preg_match('/^[A-Za-z0-9]{4,32}$/', $token)) {
            throw new \InvalidArgumentException('InventoryFixtures: the run token must be 4 to 32 letters or digits.');
        }

        $this->db = $db;
        $this->token = $token;
        $this->pid = self::processId();

        // Registered before anything can write, so every exit path cleans up.
        register_shutdown_function([$this, 'teardown']);

        // PHP runs no shutdown function on a signal it does not handle. A forked
        // worker inherits the handler: there it restores the default action and
        // raises the signal again, so the worker dies of it without running PHP's
        // shutdown (its destructors would close the connection it shares with the
        // parent).
        if (\function_exists('pcntl_async_signals') && \function_exists('pcntl_signal')) {
            pcntl_async_signals(true);

            foreach ([\SIGTERM, \SIGINT] as $signal) {
                pcntl_signal($signal, function (int $signo): void {
                    if (self::processId() !== $this->pid) {
                        pcntl_signal($signo, \SIG_DFL);

                        if (\function_exists('posix_kill')) {
                            posix_kill(self::processId(), $signo);
                        }

                        return;
                    }

                    $this->teardown();

                    exit(130);
                });
            }
        }
    }

    // =========================================================================
    //  Identity
    // =========================================================================

    /**
     * @return string This run's token.
     *
     * @since  1.10.0
     */
    public function token(): string
    {
        return $this->token;
    }

    /**
     * A fresh marker for a row a suite creates through production code (an
     * item saved through ItemModel::save takes it as its sku, a location
     * saved through LocationModel as its title), so adopt() accepts the row
     * and the fixture census finds it even if adopt() never ran.
     *
     * @return string 'INVFX-<token>-<n>'.
     *
     * @since  1.10.0
     */
    public function nextMarker(): string
    {
        return $this->markerFor(n: $this->next());
    }

    /**
     * @return string The customer e-mail every fixture order carries.
     *
     * @since  1.10.0
     */
    public function customerEmail(): string
    {
        return strtolower(self::MARKER) . '-' . $this->token . '@invalid';
    }

    /**
     * The context of this run's kernel commands: the system as actor, the
     * token as the movement note and 'INVFX-<token>' as the correlation the
     * kernel writes on every row of the command. A suite passes it to the
     * kernel commands it runs directly, so their operation rows are this
     * run's (adoptOperation() accepts them and the teardown removes them).
     *
     * @return InventoryContext
     *
     * @since  1.10.0
     */
    public function context(): InventoryContext
    {
        return new InventoryContext(correlationId: $this->runTag(), note: $this->token);
    }

    /**
     * context() with a Super User as the acting user, for the kernel commands
     * that require an operator (a line resolution, a write-off).
     *
     * @return InventoryContext
     *
     * @throws \RuntimeException When the site has no unblocked Super User.
     *
     * @since  1.10.0
     */
    public function operatorContext(): InventoryContext
    {
        return new InventoryContext(userId: $this->superUserId(), correlationId: $this->runTag(), note: $this->token);
    }

    /**
     * @return int[] Items this helper inserted (item() and cloneItem()).
     *
     * @since  1.10.0
     */
    public function createdItemIds(): array
    {
        return array_keys($this->items);
    }

    // =========================================================================
    //  Transaction
    // =========================================================================

    /**
     * Open the fixture transaction. Kernel commands nest in it as savepoints.
     *
     * @return void
     *
     * @throws \LogicException When the fixture transaction or any other one is already open:
     *                         a second START TRANSACTION would commit it implicitly.
     *
     * @since  1.10.0
     */
    public function begin(): void
    {
        if ($this->inTransaction) {
            throw new \LogicException('InventoryFixtures: begin() inside the fixture transaction.');
        }

        $depth = $this->driverDepth();

        if ($depth !== null && $depth > 0) {
            throw new \LogicException('InventoryFixtures: another transaction is open; starting one would commit it.');
        }

        $this->db->transactionStart();
        $this->inTransaction = true;
        $this->touched();
    }

    /**
     * Roll the fixture transaction back.
     *
     * @return void
     *
     * @throws \LogicException When no fixture transaction is open, or when it was ended
     *                         underneath (its rows are then committed; teardown() removes them).
     *
     * @since  1.10.0
     */
    public function rollback(): void
    {
        $this->assertOpenTransaction(command: 'rollback()');
        $this->assertTransactionAlive();

        $this->inTransaction = false;
        $this->db->transactionRollback();
        $this->realignDepth();
        $this->discardAnnounced();
        $this->forgetTransactionScoped();
    }

    /**
     * Commit the fixture transaction, for fixtures that must outlive it (a
     * location disabled after stock was staged at it, for example).
     *
     * @return void
     *
     * @throws \LogicException When no fixture transaction is open, when it was ended underneath
     *                         (checked first, so rows already committed are never reported as
     *                         refused), or when a fixture location is still enabled, a fixture
     *                         category still published, a fixture obligation claimable or a
     *                         fixture order out of the trash (nothing is committed and the
     *                         transaction stays open).
     *
     * @since  1.10.0
     */
    public function commit(): void
    {
        $this->assertOpenTransaction(command: 'commit()');
        $this->assertTransactionAlive();

        $visible = $this->visibleFixtures();

        if ($visible !== []) {
            throw new \LogicException(
                'InventoryFixtures: commit() refused while fixtures would be live on the shop: ' . implode('; ', $visible)
                . '. Disable, unpublish, settle or trash them, or roll back.',
            );
        }

        $this->inTransaction = false;
        $this->defaultCategoryInTransaction = false;
        $this->db->transactionCommit();

        // What the kernel announced inside the fixture transaction stands now.
        if ($this->db instanceof DatabaseDriver) {
            PostCommit::flush(db: $this->db);
        }
    }

    /**
     * @return bool Whether the fixture transaction is open.
     *
     * @since  1.10.0
     */
    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }

    // =========================================================================
    //  Catalogue
    // =========================================================================

    /**
     * A disposable product: unpublished, stock-managed, no projections (the
     * columns stay NULL until the kernel writes them), no backorder or safety
     * stock of its own, a marker sku, a fixture category (also as a category
     * membership, so category-scoped fields apply to it) and a name in every
     * language table.
     *
     * @param array $columns Column overrides. manage_stock may be NULL; sku must stay non-empty; a quantity
     *                       rule (quantity_min, quantity_step, quantity_max) given as a decimal string is
     *                       written as that exact text, never cast.
     *
     * @return int The item id.
     *
     * @throws \InvalidArgumentException On an id or projection key, an empty sku or an unknown column.
     *
     * @since  1.10.0
     */
    public function item(array $columns): int
    {
        $this->refuseKeys(columns: $columns, keys: ['id', ...self::PROJECTION_COLUMNS], caller: 'item()');

        $n = $this->next();
        $category = \array_key_exists('id_category_default', $columns)
            ? (int) $columns['id_category_default']
            : $this->defaultCategoryId();

        $values = array_merge([
            'sku'          => $this->markerFor(n: $n),
            'state'        => 0,
            'manage_stock' => 1,
            'backorder'    => null,
            'min_qty'      => null,
            'meta_data'    => '{}',
            'layouts'      => '{}',
            'modified'     => $this->now(),
        ], $columns, ['id_category_default' => $category]);

        $sku = $this->requireSku(value: $values['sku'], caller: 'item()');
        $itemId = $this->insertRow(table: '#__alfa_items', values: $values);
        $this->items[$itemId] = $sku;
        $this->touched();

        $this->nameRows(
            base: '#__alfa_items',
            id: $itemId,
            name: self::MARKER . ' ' . $this->token . ' item ' . $n,
            alias: strtolower(self::MARKER) . '-' . strtolower($this->token) . '-item-' . $n,
        );

        if ($category > 0) {
            $this->insertRow(table: '#__alfa_items_categories', values: ['item_id' => $itemId, 'category_id' => $category]);
        }

        return $itemId;
    }

    /**
     * A copy of an existing product row: every column except the id, with both
     * stock projections NULL, unpublished unless the overrides say otherwise and
     * a marker sku. The only INSERT ... SELECT on #__alfa_items in the tests tree.
     * The source row is read, never written; its names, prices and memberships
     * are not copied (the copy gets fixture names).
     *
     * @param int   $sourceItemId The product to copy.
     * @param array $columns      Column overrides, written in the same statement.
     *
     * @return int The copy's id.
     *
     * @throws \InvalidArgumentException On an id or projection key, an unknown column or an empty sku.
     * @throws \RuntimeException         When the source item does not exist.
     *
     * @since  1.10.0
     */
    public function cloneItem(int $sourceItemId, array $columns): int
    {
        $this->refuseKeys(columns: $columns, keys: ['id', ...self::PROJECTION_COLUMNS], caller: 'cloneItem()');

        $known = $this->columnsOf(table: '#__alfa_items');
        $unknown = array_diff(array_keys($columns), $known);

        if ($unknown !== []) {
            throw new \InvalidArgumentException('InventoryFixtures: #__alfa_items has no column ' . implode(', ', $unknown) . '.');
        }

        $exists = (int) $this->db->setQuery(
            'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__alfa_items') . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $sourceItemId,
        )->loadResult();

        if ($exists !== 1) {
            throw new \RuntimeException('InventoryFixtures: cloneItem() found no item #' . $sourceItemId . ' to copy.');
        }

        $n = $this->next();
        $overrides = array_merge(['state' => 0, 'sku' => $this->markerFor(n: $n)], $columns);
        $sku = $this->requireSku(value: $overrides['sku'], caller: 'cloneItem()');

        $insert = [];
        $select = [];

        foreach ($known as $column) {
            if ($column === 'id') {
                continue;
            }

            $insert[] = $this->db->quoteName($column);

            if (\in_array($column, self::PROJECTION_COLUMNS, true)) {
                $select[] = 'NULL';
            } elseif (\array_key_exists($column, $overrides)) {
                $select[] = $this->literal(value: $overrides[$column]);
            } else {
                $select[] = $this->db->quoteName($column);
            }
        }

        $this->db->setQuery(
            'INSERT INTO ' . $this->db->quoteName('#__alfa_items') . ' (' . implode(', ', $insert) . ')'
            . ' SELECT ' . implode(', ', $select) . ' FROM ' . $this->db->quoteName('#__alfa_items')
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $sourceItemId,
        )->execute();

        $itemId = (int) $this->db->insertid();
        $this->items[$itemId] = $sku;
        $this->touched();

        $this->nameRows(
            base: '#__alfa_items',
            id: $itemId,
            name: self::MARKER . ' ' . $this->token . ' copy ' . $n,
            alias: strtolower(self::MARKER) . '-' . strtolower($this->token) . '-copy-' . $n,
        );

        return $itemId;
    }

    /**
     * A combination of a fixture item: marker signature and sku, published,
     * inheriting the item's stock management, no default flag. The projection
     * columns are not written (the schema defaults apply). It carries no value
     * links; linkValues() adds them when a suite needs the storefront to
     * resolve it.
     *
     * @param int   $itemId  A fixture item.
     * @param array $columns Column overrides (manage_stock, state, default_on, backorder, ...); a quantity
     *                       rule given as a decimal string is written as that exact text, never cast.
     *
     * @return int The combination id.
     *
     * @throws \InvalidArgumentException On an id, item_id, signature or projection key, an unknown
     *                                   column, or an item that is not a fixture.
     *
     * @since  1.10.0
     */
    public function combination(int $itemId, array $columns): int
    {
        $this->refuseKeys(columns: $columns, keys: ['id', 'item_id', 'signature', ...self::PROJECTION_COLUMNS], caller: 'combination()');
        $this->assertFixtureItem(itemId: $itemId);

        $n = $this->next();
        $values = array_merge([
            'sku'          => $this->markerFor(n: $n),
            'default_on'   => 0,
            'manage_stock' => null,
            'state'        => 1,
            'ordering'     => 0,
        ], $columns, [
            'item_id'   => $itemId,
            'signature' => strtolower(self::MARKER) . '-' . $this->token . '-' . $n,
        ]);

        $combinationId = $this->insertRow(table: '#__alfa_item_combinations', values: $values);
        $this->combinations[$combinationId] = $itemId;
        $this->touched();

        return $combinationId;
    }

    /**
     * Link a fixture combination to fixture field values, so the storefront
     * resolves it from a selection of those values.
     *
     * @param int   $combinationId A fixture combination.
     * @param int[] $valueIds      Values of a field made by choiceField().
     *
     * @return void
     *
     * @throws \InvalidArgumentException On a combination or value this helper did not make.
     *
     * @since  1.10.0
     */
    public function linkValues(int $combinationId, array $valueIds): void
    {
        $itemId = $this->combinations[$combinationId] ?? 0;

        if ($itemId === 0) {
            throw new \InvalidArgumentException('InventoryFixtures: combination #' . $combinationId . ' is not a fixture of this run.');
        }

        foreach ($valueIds as $valueId) {
            if (!isset($this->values[(int) $valueId])) {
                throw new \InvalidArgumentException('InventoryFixtures: value #' . (int) $valueId . ' is not a fixture of this run.');
            }
        }

        $this->touched();

        foreach (array_unique(array_map('intval', $valueIds)) as $valueId) {
            $this->insertRow(
                table: '#__alfa_item_combination_values',
                values: ['combination_id' => $combinationId, 'value_id' => $valueId],
            );
        }
    }

    /**
     * A disposable category, named in every language table and marked in its
     * meta data. A published one exists only inside begin().
     *
     * @param int $state The category state.
     *
     * @return int The category id.
     *
     * @throws \LogicException When a published category is asked for outside begin().
     *
     * @since  1.10.0
     */
    public function category(int $state): int
    {
        $this->assertNotLive(state: $state, what: 'published category');

        $n = $this->next();
        $marker = $this->categoryMarker();
        $categoryId = $this->insertRow(table: '#__alfa_categories', values: [
            'parent_id'    => 0,
            'meta_data'    => $marker,
            'layouts'      => '{}',
            'list_options' => '{}',
            'state'        => $state,
            'created_by'   => 0,
            'modified'     => $this->now(),
            'modified_by'  => 0,
            'ordering'     => 0,
        ]);
        $this->categories[$categoryId] = $marker;
        $this->touched();

        $this->nameRows(
            base: '#__alfa_categories',
            id: $categoryId,
            name: self::MARKER . ' ' . $this->token . ' category ' . $n,
            alias: strtolower(self::MARKER) . '-' . strtolower($this->token) . '-category-' . $n,
        );

        return $categoryId;
    }

    /**
     * A published choice field with its values, scoped to a fixture category,
     * so it is a variant or option candidate for fixture items in that
     * category and for nothing else in the shop. The field is written
     * unpublished and published last: a field without a category scope
     * applies to every category, so it is never published before its scope
     * row exists. It is marked in its params (fieldMarker()), never by its
     * key: from 2.3.0 an item field has none.
     *
     * @param string[] $values     Value labels, in order (distinct, non-empty).
     * @param int      $categoryId A category made by category().
     *
     * @return array{field_id: int, values: array<string, int>} The field and its value ids by label.
     *
     * @throws \InvalidArgumentException On no values, a blank or repeated label, or a category this
     *                                   helper did not make.
     *
     * @since  1.10.0
     */
    public function choiceField(array $values, int $categoryId): array
    {
        if (!isset($this->categories[$categoryId])) {
            throw new \InvalidArgumentException(
                'InventoryFixtures: choiceField() is scoped to a fixture category; category #' . $categoryId . ' is not one.',
            );
        }

        if ($values === []) {
            throw new \InvalidArgumentException('InventoryFixtures: choiceField() takes at least one value.');
        }

        $labels = array_map('strval', array_values($values));

        if (\in_array('', $labels, true) || \count(array_unique($labels)) !== \count($labels)) {
            throw new \InvalidArgumentException('InventoryFixtures: choiceField() labels must be distinct and non-empty.');
        }

        $n = $this->next();
        $marker = $this->fieldMarker();
        // A 2.2.x docroot still has the key column, NOT NULL and unique: it gets a word of this run there, which
        // nothing reads.
        $key = \in_array('field_name', $this->columnsOf(table: '#__alfa_item_fields'), true)
            ? ['field_name' => strtolower(self::MARKER) . '_' . strtolower($this->token) . '_' . $n]
            : [];
        $fieldId = $this->insertRow(table: '#__alfa_item_fields', values: $key + [
            'type'            => 'choice',
            'informational'   => 0,
            'required'        => 0,
            'filterable'      => 0,
            'searchable'      => 0,
            'show_on_listing' => 0,
            'params'          => $marker,
            'state'           => 0,
            'ordering'        => 0,
        ]);
        $this->fields[$fieldId] = $marker;
        $this->touched();

        $this->nameRows(base: '#__alfa_item_fields', id: $fieldId, name: self::MARKER . ' ' . $this->token . ' field ' . $n, alias: null);
        $this->insertRow(table: '#__alfa_item_field_categories', values: ['item_field_id' => $fieldId, 'category_id' => $categoryId]);

        $ids = [];

        foreach ($labels as $ordering => $label) {
            $valueId = $this->insertRow(table: '#__alfa_item_field_values', values: [
                'item_field_id' => $fieldId,
                'params'        => json_encode(['invfx' => $this->token]),
                'state'         => 1,
                'ordering'      => $ordering,
            ]);
            $this->values[$valueId] = $fieldId;

            $this->nameRows(
                base: '#__alfa_item_field_values',
                id: $valueId,
                name: $label,
                alias: strtolower(self::MARKER) . '-' . strtolower($this->token) . '-value-' . $valueId,
            );

            $ids[$label] = $valueId;
        }

        // Published only now that its scope row exists (and still only if it carries this run's marker).
        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__alfa_item_fields')
            . ' SET ' . $this->db->quoteName('state') . ' = 1'
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $fieldId
            . ' AND ' . $this->db->quoteName('params') . ' = ' . $this->db->quote($marker),
        )->execute();

        return ['field_id' => $fieldId, 'values' => $ids];
    }

    /**
     * A published price row for a fixture item or one of its combinations,
     * for every currency, group, user and country (0 in each scope column:
     * the pricing reader matches 0 or the visitor's own value, never NULL).
     *
     * @param int      $itemId        A fixture item.
     * @param int|null $combinationId One of its combinations, or null for the item.
     * @param float    $value         The price.
     *
     * @return int The price row id.
     *
     * @throws \InvalidArgumentException On an item that is not a fixture or a combination of another item.
     *
     * @since  1.10.0
     */
    public function price(int $itemId, ?int $combinationId, float $value): int
    {
        $this->assertFixtureItem(itemId: $itemId);

        if ($combinationId !== null && $combinationId > 0) {
            $this->assertCombinationOf(itemId: $itemId, combinationId: $combinationId);
        }

        $priceId = $this->insertRow(table: '#__alfa_items_prices', values: [
            'value'          => $value,
            'item_id'        => $itemId,
            'combination_id' => $combinationId !== null && $combinationId > 0 ? $combinationId : null,
            'mode'           => 'price',
            'currency_id'    => 0,
            'usergroup_id'   => 0,
            'user_id'        => 0,
            'country_id'     => 0,
            'state'          => 1,
            'ordering'       => 0,
        ]);
        $this->touched();

        return $priceId;
    }

    /**
     * Restrict a fixture item to one user group, so a committed published
     * fixture is visible to that group only.
     *
     * @param int $itemId  A fixture item.
     * @param int $groupId The group (normally superUserGroupId()).
     *
     * @return void
     *
     * @throws \InvalidArgumentException On an item that is not a fixture.
     *
     * @since  1.10.0
     */
    public function restrictToGroup(int $itemId, int $groupId): void
    {
        $this->assertFixtureItem(itemId: $itemId);

        $present = (int) $this->db->setQuery(
            'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__alfa_items_usergroups')
            . ' WHERE ' . $this->db->quoteName('item_id') . ' = ' . $itemId
            . ' AND ' . $this->db->quoteName('usergroup_id') . ' = ' . $groupId,
        )->loadResult();

        if ($present === 0) {
            $this->touched();
            $this->insertRow(table: '#__alfa_items_usergroups', values: ['item_id' => $itemId, 'usergroup_id' => $groupId]);
        }
    }

    /**
     * Restrict a fixture item to one user, so a committed published fixture is
     * visible to that shopper only (for storefront arms that act as an
     * ordinary customer rather than a Super User).
     *
     * @param int $itemId A fixture item.
     * @param int $userId The user (an existing account).
     *
     * @return void
     *
     * @throws \InvalidArgumentException On an item that is not a fixture or a user id below 1.
     *
     * @since  1.10.0
     */
    public function restrictToUser(int $itemId, int $userId): void
    {
        $this->assertFixtureItem(itemId: $itemId);

        if ($userId <= 0) {
            throw new \InvalidArgumentException('InventoryFixtures: restrictToUser() takes an existing user id.');
        }

        $present = (int) $this->db->setQuery(
            'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__alfa_items_users')
            . ' WHERE ' . $this->db->quoteName('item_id') . ' = ' . $itemId
            . ' AND ' . $this->db->quoteName('user_id') . ' = ' . $userId,
        )->loadResult();

        if ($present === 0) {
            $this->touched();
            $this->insertRow(table: '#__alfa_items_users', values: ['item_id' => $itemId, 'user_id' => $userId]);
        }
    }

    /**
     * The top-most user group that holds core.admin on the site root.
     *
     * @return int The group id.
     *
     * @throws \RuntimeException When no group holds it.
     *
     * @since  1.10.0
     */
    public function superUserGroupId(): int
    {
        if ($this->superUserGroup !== null) {
            return $this->superUserGroup;
        }

        $groups = $this->superUserGroups();

        if ($groups === []) {
            throw new \RuntimeException('InventoryFixtures: no user group holds core.admin.');
        }

        return $this->superUserGroup = $groups[0];
    }

    // =========================================================================
    //  Pricing rules
    // =========================================================================

    /**
     * A tax on the products of one fixture category and on nothing else: "only
     * this tax", ordered below every tax that exists when it is made, so the
     * pricing reads it first for those products and applies it alone. Named
     * in every language table (an order line freezes the name); the
     * description carries this run's marker where the language table has one.
     * Written unpublished and published once its category scope and names
     * exist, since a tax without a category scope applies to every product.
     *
     * @param float  $value      The rate in percent, above 0 (the pricing skips a 0% rate).
     * @param string $name       The name, in every language.
     * @param int    $categoryId A category made by category().
     *
     * @return int The tax id.
     *
     * @throws \InvalidArgumentException On a category this helper did not make, a rate not above 0 or an empty name.
     *
     * @since  1.10.0
     */
    public function tax(float $value, string $name, int $categoryId): int
    {
        $this->assertRuleInput(value: $value, name: $name, categoryId: $categoryId, caller: 'tax()');

        $n = $this->next();
        $taxId = $this->insertRow(table: '#__alfa_taxes', values: [
            'value'       => $value,
            'behavior'    => 0,
            'state'       => 0,
            'created_by'  => 0,
            'modified'    => $this->now(),
            'modified_by' => 0,
            'ordering'    => $this->orderingBelowAll(table: '#__alfa_taxes'),
        ]);
        $this->taxes[$taxId] = $categoryId;
        $this->touched();

        $this->nameRows(base: '#__alfa_taxes', id: $taxId, name: $name, alias: null, extra: ['desc' => $this->markerFor(n: $n)]);
        $this->scopeAndPublish(table: '#__alfa_taxes', ruleId: $taxId, categoryId: $categoryId);

        return $taxId;
    }

    /**
     * A catalogue discount on the products of one fixture category and on
     * nothing else: a percentage applied before tax, "only this discount",
     * ordered below every discount that exists when it is made, so the pricing
     * reads it first for those products and applies it alone. Named in every
     * language table, with no separate customer-facing name; its description
     * carries this run's marker. Written unpublished and published once its
     * category scope and names exist, since a discount without a category
     * scope applies to every product.
     *
     * @param float  $value      The percentage, above 0 and at most 100.
     * @param string $name       The name, in every language.
     * @param int    $categoryId A category made by category().
     *
     * @return int The discount id.
     *
     * @throws \InvalidArgumentException On a category this helper did not make, a percentage outside
     *                                   (0, 100] or an empty name.
     *
     * @since  1.10.0
     */
    public function discount(float $value, string $name, int $categoryId): int
    {
        $this->assertRuleInput(value: $value, name: $name, categoryId: $categoryId, caller: 'discount()');

        if ($value > 100.0) {
            throw new \InvalidArgumentException('InventoryFixtures: discount() takes a percentage of at most 100.');
        }

        $discountId = $this->insertRow(table: '#__alfa_discounts', values: [
            'desc'             => $this->markerFor(n: $this->next()),
            'value'            => $value,
            'is_amount'        => 0,
            'behavior'         => 0,
            'apply_before_tax' => 1,
            'state'            => 0,
            'created_by'       => 0,
            'modified'         => $this->now(),
            'modified_by'      => 0,
            'ordering'         => $this->orderingBelowAll(table: '#__alfa_discounts'),
        ]);
        $this->discounts[$discountId] = $categoryId;
        $this->touched();

        $this->nameRows(base: '#__alfa_discounts', id: $discountId, name: $name, alias: null);
        $this->scopeAndPublish(table: '#__alfa_discounts', ruleId: $discountId, categoryId: $categoryId);

        return $discountId;
    }

    /**
     * A coupon: an order-class cart rule that takes a fixed amount, tax
     * included, off the cart when its code is held on the cart, with no
     * conditions, minimum, targeting, cap or usage limit, and also on lines
     * that already carry a catalogue discount. Named in every language table,
     * with no separate customer-facing name (an order freezes the name); its
     * description carries this run's marker. Published once its names exist.
     *
     * @param string $code  The code, starting with this run's marker prefix ('INVFX-<token>-'), at most 64 characters.
     * @param string $name  The name, in every language.
     * @param float  $value The amount, tax included, above 0.
     *
     * @return int The cart rule id.
     *
     * @throws \InvalidArgumentException On a code without this run's prefix or longer than its column, an
     *                                   empty name or an amount not above 0.
     *
     * @since  1.10.0
     */
    public function coupon(string $code, string $name, float $value): int
    {
        if (!str_starts_with($code, $this->markerPrefix()) || \strlen($code) > 64) {
            throw new \InvalidArgumentException(
                'InventoryFixtures: a coupon code starts with "' . $this->markerPrefix() . '" and holds at most 64 characters.',
            );
        }

        if (trim($name) === '' || !is_finite($value) || $value <= 0.0) {
            throw new \InvalidArgumentException('InventoryFixtures: coupon() takes a name and an amount above 0.');
        }

        $now = $this->now();
        $ruleId = $this->insertRow(table: '#__alfa_cart_rules', values: [
            'description'          => $this->markerFor(n: $this->next()),
            'code'                 => $code,
            'discount_class'       => 'order',
            'action'               => 'amount',
            'action_value'         => $value,
            'max_discount_amount'  => 0,
            'discount_base'        => 'cart',
            'exclude_discounted'   => 0,
            'min_amount'           => 0,
            'usage_limit_total'    => 0,
            'usage_limit_per_user' => 0,
            'state'                => 0,
            'created'              => $now,
            'created_by'           => 0,
            'modified'             => $now,
            'modified_by'          => 0,
        ]);
        $this->coupons[$ruleId] = $code;
        $this->touched();

        $this->nameRows(base: '#__alfa_cart_rules', id: $ruleId, name: $name, alias: null);

        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__alfa_cart_rules')
            . ' SET ' . $this->db->quoteName('state') . ' = 1'
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $ruleId
            . ' AND ' . $this->db->quoteName('code') . ' = ' . $this->db->quote($code),
        )->execute();

        return $ruleId;
    }

    // =========================================================================
    //  Locations
    // =========================================================================

    /**
     * A disposable, non-default location with a marker title. An enabled one
     * exists only inside begin().
     *
     * @param string $title Suffix for the marker title (may be empty).
     * @param int    $state 1 enabled, 0 disabled.
     *
     * @return int The location id.
     *
     * @throws \LogicException When an enabled location is asked for outside begin().
     *
     * @since  1.10.0
     */
    public function location(string $title, int $state): int
    {
        $this->assertNotLive(state: $state, what: 'enabled location');

        $fullTitle = $this->markerFor(n: $this->next()) . ($title !== '' ? ' ' . $title : '');
        $locationId = $this->insertRow(table: '#__alfa_inventory_locations', values: [
            'title'         => $fullTitle,
            'location_type' => 'physical',
            'capabilities'  => 'storage,fulfillment',
            'kind'          => '',
            'is_default'    => 0,
            'state'         => $state,
            'ordering'      => 0,
            'created'       => $this->now(),
        ]);
        $this->locations[$locationId] = $fullTitle;
        $this->touched();

        return $locationId;
    }

    /**
     * Set a fixture location's state directly (no projection is moved). Used
     * to disable a location after stock was staged at it inside begin().
     *
     * @param int $locationId A location made by location().
     * @param int $state      1 enabled, 0 disabled.
     *
     * @return void
     *
     * @throws \InvalidArgumentException On a location this helper did not make.
     * @throws \LogicException           When enabling outside begin() or after the fixture transaction
     *                                   was ended underneath (disabling is always allowed).
     *
     * @since  1.10.0
     */
    public function setLocationState(int $locationId, int $state): void
    {
        if (!isset($this->locations[$locationId])) {
            throw new \InvalidArgumentException('InventoryFixtures: location #' . $locationId . ' is not a fixture of this run.');
        }

        $this->assertNotLive(state: $state, what: 'enabled location');

        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__alfa_inventory_locations')
            . ' SET ' . $this->db->quoteName('state') . ' = ' . $state
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $locationId
            . ' AND ' . $this->db->quoteName('title') . ' = ' . $this->db->quote($this->locations[$locationId]),
        )->execute();
    }

    // =========================================================================
    //  Kernel staging (production commands)
    // =========================================================================

    /**
     * Receive stock into a fixture unit: a positive change at the location, by the one command the stock editors (the
     * product form, the variants' grid and windows) and the REST API write stock with (InventoryCommands::adjust(), a
     * delta line), under this run's source and context.
     *
     * @param int      $itemId        A fixture item.
     * @param int|null $combinationId Its combination, or null for the item.
     * @param float    $quantity      Positive quantity.
     * @param int|null $locationId    Target; null = the default location.
     *
     * @return array|null The applied line ({line, item_id, combination_id, location_id, before, after, delta, operation_id}).
     *
     * @throws \RuntimeException When the command refuses the line, with its sentences.
     *
     * @since  1.10.0
     */
    public function receive(int $itemId, ?int $combinationId, float $quantity, ?int $locationId = null): ?array
    {
        $this->assertFixtureItem(itemId: $itemId);
        $this->touched();

        $adjustment = InventoryCommands::adjust()
            ->source(type: self::SOURCE_TYPE, id: 0)
            ->by(context: $this->context())
            ->delta(
                itemId: $itemId,
                combinationId: $combinationId,
                locationId: $locationId ?? (new InventoryService())->defaultLocationId(),
                quantity: $quantity,
            )
            ->apply();

        if (!$adjustment->applied) {
            throw new \RuntimeException('InventoryFixtures: receiving ' . $quantity . ' into item #' . $itemId
                . ($combinationId !== null ? ' combination #' . $combinationId : '') . ' was refused: '
                . implode(' ', array_map(static fn ($refusal): string => (string) $refusal->sentence, $adjustment->refusals)));
        }

        $result = $adjustment->lines[0] ?? null;
        $this->recordOperation(result: $result);

        return $result;
    }

    /**
     * Adjust a fixture unit by a signed delta through the kernel.
     *
     * @param int      $itemId        A fixture item.
     * @param int|null $combinationId Its combination, or null for the item.
     * @param float    $quantityDelta Signed correction.
     * @param int|null $locationId    Target; null = the default location.
     *
     * @return array|null The kernel's result.
     *
     * @since  1.10.0
     */
    public function adjust(int $itemId, ?int $combinationId, float $quantityDelta, ?int $locationId = null): ?array
    {
        $this->assertFixtureItem(itemId: $itemId);
        $this->touched();

        $result = (new InventoryService())->adjust(
            itemId: $itemId,
            combinationId: $combinationId,
            quantityDelta: $quantityDelta,
            locationId: $locationId,
            sourceType: self::SOURCE_TYPE,
            sourceId: 0,
            context: $this->context(),
        );
        $this->recordOperation(result: $result);

        return $result;
    }

    /**
     * Reserve a fixture unit through the kernel, anchored on a fixture order
     * so the reservation, and every later command on it, stays keyed to this run.
     *
     * @param int      $itemId        A fixture item.
     * @param int|null $combinationId Its combination, or null for the item.
     * @param float    $quantity      Quantity to reserve.
     * @param int      $sourceId      A fixture order id (see order()).
     * @param int|null $lineId        One of that order's lines, or null.
     *
     * @return array The kernel's result.
     *
     * @throws \InvalidArgumentException On an item, order or line that is not a fixture.
     *
     * @since  1.10.0
     */
    public function reserve(int $itemId, ?int $combinationId, float $quantity, int $sourceId, ?int $lineId = null): array
    {
        $this->assertFixtureItem(itemId: $itemId);
        $this->assertOrderAnchor(sourceType: self::SOURCE_TYPE, sourceId: $sourceId, lineId: $lineId);
        $this->touched();

        $result = (new InventoryService())->reserve(
            lines: [[
                'item_id'        => $itemId,
                'combination_id' => $combinationId,
                'quantity'       => $quantity,
                'line_id'        => $lineId,
            ]],
            sourceType: self::SOURCE_TYPE,
            sourceId: $sourceId,
            context: $this->context(),
        );
        $this->recordOperation(result: $result);

        return $result;
    }

    /**
     * Bring a fixture item's stored figures, and its combinations', to what
     * its stock records say, through the kernel's audited repair. For figures
     * a raw staging write leaves behind as a side effect (a tracking flag
     * written with setManageStock(), a combination attached to a stocked
     * product), so an arm starts from figures that agree with the ledger.
     *
     * @param int $itemId A fixture item.
     *
     * @return array The kernel's result ({operation_id, corrected, corrections}).
     *
     * @since  1.10.0
     */
    public function reconcile(int $itemId): array
    {
        $this->assertFixtureItem(itemId: $itemId);
        $this->touched();

        $result = (new InventoryService())->reconcile(
            itemId: $itemId,
            sourceType: 'inventory_repair',
            sourceId: $itemId,
            context: $this->context(),
        );
        $this->recordOperation(result: $result);

        return $result;
    }

    /**
     * Archive a fixture product through the kernel's archive command, as the
     * catalogue does: the kernel refuses while any identity of the product
     * holds stock or claims, or its figures disagree with its stock records
     * (its exception reaches the caller and nothing is written); otherwise the
     * product's state becomes archived and every identity of it historical.
     * The state is written by this helper, on the fixture row only.
     *
     * @param int $itemId A fixture item.
     *
     * @return array The kernel's result ({operation_ids, written}).
     *
     * @throws \InvalidArgumentException On an item that is not a fixture.
     *
     * @since  1.10.0
     */
    public function archiveItem(int $itemId): array
    {
        $this->assertFixtureItem(itemId: $itemId);
        $this->touched();

        $sku = $this->items[$itemId] ?? $this->adoptedItems[$itemId];

        $result = (new InventoryService())->changeItemArchive(
            itemIds: [$itemId],
            archive: true,
            write: function () use ($itemId, $sku): void {
                $this->db->setQuery(
                    'UPDATE ' . $this->db->quoteName('#__alfa_items')
                    . ' SET ' . $this->db->quoteName('state') . ' = ' . CombinationState::ARCHIVED
                    . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $itemId
                    . ' AND ' . $this->db->quoteName('sku') . ' = ' . $this->db->quote($sku),
                )->execute();
            },
            context: $this->context(),
        );

        foreach ($result['operation_ids'] ?? [] as $operationId) {
            if ((string) $operationId !== '') {
                $this->operationIds[(string) $operationId] = true;
            }
        }

        return $result;
    }

    /**
     * The stock rows of a fixture unit, by location.
     *
     * @param int      $itemId        A fixture item.
     * @param int|null $combinationId Its combination, or null for the item.
     *
     * @return array<int, int> location id => stock row id.
     *
     * @since  1.10.0
     */
    public function stockRowIds(int $itemId, ?int $combinationId): array
    {
        $this->assertFixtureItem(itemId: $itemId);

        $rows = $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . ', ' . $this->db->quoteName('location_id')
            . ' FROM ' . $this->db->quoteName('#__alfa_inventory_stock')
            . ' WHERE ' . $this->db->quoteName('item_id') . ' = ' . $itemId
            . ' AND ' . $this->db->quoteName('combination_id') . ' = ' . (int) $combinationId
            . ' ORDER BY ' . $this->db->quoteName('location_id'),
        )->loadObjectList() ?: [];

        $map = [];

        foreach ($rows as $row) {
            $map[(int) $row->location_id] = (int) $row->id;
        }

        return $map;
    }

    // =========================================================================
    //  Orders and obligations
    // =========================================================================

    /**
     * A trashed order of this run with one line per entry, so kernel commands
     * in a suite may use sourceType 'order' with its id and its line ids. It
     * has no status and no customer account. Once the lines exist they are
     * placed through the kernel's placement record, as a real order's lines
     * are, so each carries whether its stock identity tracks stock at this
     * moment; a later change of that tracking does not change it. A line
     * whose entry says 'provenance' => false gets no placement record: a
     * line placed before those records existed, which the kernel judges by
     * its own reservations and deductions.
     *
     * @param array $lines Entries {item_id (a fixture item), combination_id (int|null), quantity (whole),
     *                     provenance (bool, optional; false = no placement record)}.
     *
     * @return array{order_id: int, line_ids: int[]}
     *
     * @throws \InvalidArgumentException On no lines, an item that is not a fixture, a fractional quantity or
     *                                   a provenance value that is not a bool.
     * @throws \LogicException           When the kernel recorded no placement for a line that asked for one.
     *
     * @since  1.10.0
     */
    public function order(array $lines): array
    {
        if ($lines === []) {
            throw new \InvalidArgumentException('InventoryFixtures: order() takes at least one line.');
        }

        foreach ($lines as $line) {
            $this->assertFixtureItem(itemId: (int) ($line['item_id'] ?? 0));
            $quantity = (float) ($line['quantity'] ?? 0);

            if ($quantity < 0 || floor($quantity) !== $quantity) {
                throw new \InvalidArgumentException('InventoryFixtures: an order line quantity is a whole number of units.');
            }

            if (\array_key_exists('provenance', $line) && !\is_bool($line['provenance'])) {
                throw new \InvalidArgumentException('InventoryFixtures: an order line\'s provenance is true or false.');
            }
        }

        $n = $this->next();
        $reference = $this->referencePrefix() . $n;

        if (\strlen($reference) > 20) {
            throw new \RuntimeException('InventoryFixtures: the order reference outgrew its column.');
        }

        $now = $this->now();

        // An order states its currency: the shop's default, as placement reads it.
        $currency = Currency::getDefault();
        $orderId = $this->insertRow(table: '#__alfa_orders', values: [
            'reference'           => $reference,
            'customer_name'       => self::MARKER . ' ' . $this->token,
            'customer_email'      => $this->customerEmail(),
            'customer_is_guest'   => 1,
            'source'              => 'admin',
            'state'               => -2,
            'id_currency'         => (int) $currency->getId(),
            'currency_scale'      => $currency->getDecimalPlaces(),
            'id_payment_currency' => (int) $currency->getId(),
            'created'             => $now,
            'created_by'          => 0,
            'modified'            => $now,
        ]);
        $this->orders[$orderId] = $reference;
        $this->touched();

        $language = (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
        $lineIds = [];
        $placed = [];

        foreach (array_values($lines) as $index => $line) {
            $itemId = (int) $line['item_id'];
            $combinationId = (int) ($line['combination_id'] ?? 0);

            $lineId = $this->insertRow(table: '#__alfa_order_items', values: [
                'id_item'            => $itemId,
                'id_order'           => $orderId,
                'id_combination'     => $combinationId > 0 ? $combinationId : null,
                'id_shipment_method' => 0,
                'name'               => json_encode([$language => self::MARKER . ' ' . $this->token . ' line ' . ($index + 1)]),
                'sku'                => $this->items[$itemId] ?? $this->adoptedItems[$itemId],
                'quantity'           => (int) $line['quantity'],
            ]);
            $this->orderLines[$lineId] = $orderId;
            $lineIds[] = $lineId;

            if (($line['provenance'] ?? true) === true) {
                $placed[] = $lineId;
            }
        }

        if ($placed !== []) {
            $this->placeLines(lineIds: $placed);
        }

        return ['order_id' => $orderId, 'line_ids' => $lineIds];
    }

    /**
     * An unapplied stock-effect obligation on a fixture unit: a one-line
     * fixture order plus its outbox row, claimed by this run at a time no
     * stale-claim window reaches, so no drain ever takes it and it is never
     * reported as stranded.
     *
     * @param int      $itemId        A fixture item.
     * @param int|null $combinationId Its combination, or null for the item.
     *
     * @return int The order id (the obligation is the outbox row with source_type
     *             'test_fixture' and that source id).
     *
     * @since  1.10.0
     */
    public function pendingEffect(int $itemId, ?int $combinationId): int
    {
        $order = $this->order(lines: [['item_id' => $itemId, 'combination_id' => $combinationId, 'quantity' => 1]]);
        $this->outboxRow(orderId: $order['order_id'], status: 'claimed');

        return $order['order_id'];
    }

    /**
     * A stock-effect obligation of a fixture order in any state, for outbox
     * arms. Outside begin() only 'claimed' (never claimable) and 'refused'
     * may be written, so a live drain can never pick the row up.
     *
     * @param int    $orderId A fixture order.
     * @param string $status  pending | claimed | applied | failed | refused.
     *
     * @return int The outbox row id.
     *
     * @throws \InvalidArgumentException On an order that is not a fixture or an unknown status.
     * @throws \LogicException           On a claimable status outside begin(), or once the fixture
     *                                   transaction was ended underneath.
     *
     * @since  1.10.0
     */
    public function effectObligation(int $orderId, string $status): int
    {
        if (!isset($this->orders[$orderId])) {
            throw new \InvalidArgumentException('InventoryFixtures: order #' . $orderId . ' is not a fixture of this run.');
        }

        if (!\in_array($status, self::OUTBOX_STATUSES, true)) {
            throw new \InvalidArgumentException('InventoryFixtures: unknown obligation status "' . $status . '".');
        }

        if (!\in_array($status, self::OUTBOX_STATUSES_COMMITTABLE, true)) {
            $this->assertTransactionAlive();

            if (!$this->inTransaction) {
                throw new \LogicException(
                    'InventoryFixtures: a "' . $status . '" obligation is claimable; it is staged only inside begin().',
                );
            }
        }

        return $this->outboxRow(orderId: $orderId, status: $status);
    }

    /**
     * The stock-claim obligation of a fixture order as a drain leaves it when
     * the inventory service refused it (an order line whose stock identity is
     * gone): status 'refused', claimed and settled once under this run's
     * claim token, the order's current status as its version token. A refused
     * obligation is never claimed again until something re-opens it (a line
     * resolution, a new status), so it may be committed. What a drain applies
     * once it is re-opened follows the order's status (see orderStatusKind()).
     *
     * @param int $orderId A fixture order.
     *
     * @return int The outbox row id.
     *
     * @throws \InvalidArgumentException On an order that is not a fixture.
     * @throws \LogicException           When the order already carries a stock-claim obligation (one per order).
     *
     * @since  1.10.0
     */
    public function refusedEffect(int $orderId): int
    {
        if (!isset($this->orders[$orderId])) {
            throw new \InvalidArgumentException('InventoryFixtures: order #' . $orderId . ' is not a fixture of this run.');
        }

        $present = (int) $this->db->setQuery(
            'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__alfa_inventory_effect_outbox')
            . ' WHERE ' . $this->db->quoteName('source_type') . ' = ' . $this->db->quote(self::ORDER_CLAIM_SOURCE)
            . ' AND ' . $this->db->quoteName('source_id') . ' = ' . $orderId,
        )->loadResult();

        if ($present > 0) {
            throw new \LogicException('InventoryFixtures: order #' . $orderId . ' already carries a stock-claim obligation.');
        }

        $statusId = (int) $this->db->setQuery(
            'SELECT COALESCE(' . $this->db->quoteName('id_order_status') . ', 0) FROM ' . $this->db->quoteName('#__alfa_orders')
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $orderId,
        )->loadResult();
        $now = $this->db->quote($this->now());

        $this->db->setQuery(
            'INSERT INTO ' . $this->db->quoteName('#__alfa_inventory_effect_outbox')
            . ' (' . $this->db->quoteName('source_type') . ', ' . $this->db->quoteName('source_id') . ', '
            . $this->db->quoteName('order_id') . ', ' . $this->db->quoteName('payload') . ', '
            . $this->db->quoteName('status') . ', ' . $this->db->quoteName('attempts') . ', '
            . $this->db->quoteName('claim_token') . ', ' . $this->db->quoteName('claimed_at') . ', '
            . $this->db->quoteName('last_error') . ', ' . $this->db->quoteName('created') . ', '
            . $this->db->quoteName('modified') . ')'
            . ' VALUES (' . $this->db->quote(self::ORDER_CLAIM_SOURCE) . ', ' . $orderId . ', ' . $orderId . ', '
            . $this->db->quote((string) $statusId) . ", 'refused', 1, " . $this->db->quote($this->runTag()) . ', ' . $now . ', '
            . $this->db->quote(self::MARKER . ' staged refusal') . ', ' . $now . ', ' . $now . ')',
        )->execute();

        $outboxId = (int) $this->db->insertid();
        $this->outbox[$outboxId] = $orderId;
        $this->touched();

        return $outboxId;
    }

    /**
     * Point a fixture order at an existing order status of a kind and take it
     * out of the trash, so it counts as open, completed or cancelled wherever
     * an order's state and status decide that (an order is open while it is
     * not trashed and its status is neither a cancellation nor a completion).
     * The status is picked read-only, the first published one of the kind by
     * ordering, and no status row is written. The order row is set directly:
     * no transition runs, so no stock effect, document or e-mail follows. A
     * non-trashed order is live in the back office, so this happens only
     * inside begin() and goes with its rollback; commit() refuses while the
     * order is out of the trash.
     *
     * @param int    $orderId A fixture order.
     * @param string $kind    open | completed | cancelled.
     *
     * @return int The status id the order now carries.
     *
     * @throws \InvalidArgumentException On an order that is not a fixture or an unknown kind.
     * @throws \LogicException           Outside begin(), or once the fixture transaction was ended underneath.
     * @throws \RuntimeException         When no published status of that kind exists.
     *
     * @since  1.10.0
     */
    public function orderStatusKind(int $orderId, string $kind): int
    {
        if (!isset($this->orders[$orderId])) {
            throw new \InvalidArgumentException('InventoryFixtures: order #' . $orderId . ' is not a fixture of this run.');
        }

        if (!isset(self::ORDER_STATUS_KINDS[$kind])) {
            throw new \InvalidArgumentException('InventoryFixtures: unknown order status kind "' . $kind . '" (open, completed, cancelled).');
        }

        $this->assertTransactionAlive();

        if (!$this->inTransaction) {
            throw new \LogicException(
                'InventoryFixtures: orderStatusKind() takes an order out of the trash only inside begin(); committed it would be live in the back office.',
            );
        }

        [$cancelled, $completed] = self::ORDER_STATUS_KINDS[$kind];
        $conditions = [
            $this->db->quoteName('state') . ' = 1',
            'COALESCE(' . $this->db->quoteName('is_cancelled') . ', 0) = ' . $cancelled,
        ];

        if ($completed !== null) {
            $conditions[] = 'COALESCE(' . $this->db->quoteName('is_completed') . ', 0) = ' . $completed;
        }

        $statusId = (int) $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName('#__alfa_orders_statuses')
            . ' WHERE ' . implode(' AND ', $conditions)
            . ' ORDER BY ' . $this->db->quoteName('ordering') . ', ' . $this->db->quoteName('id'),
            0,
            1,
        )->loadResult();

        if ($statusId <= 0) {
            throw new \RuntimeException('InventoryFixtures: no published order status of the kind "' . $kind . '".');
        }

        $reference = $this->orders[$orderId];

        $this->touched();
        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__alfa_orders')
            . ' SET ' . $this->db->quoteName('id_order_status') . ' = ' . $statusId . ', ' . $this->db->quoteName('state') . ' = 1'
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $orderId
            . ' AND (' . $this->db->quoteName('customer_email') . ' = ' . $this->db->quote($this->customerEmail())
            . ($reference !== '' ? ' OR ' . $this->db->quoteName('reference') . ' = ' . $this->db->quote($reference) : '')
            . ')',
        )->execute();

        return $statusId;
    }

    // =========================================================================
    //  Order-history shapes (identities the catalogue no longer offers)
    // =========================================================================

    /**
     * A product sold on its own stock before it had combinations: the shape a
     * catalogue can no longer reach, since a first combination is refused
     * while the product holds stock. A plain stock-managed fixture item
     * receives $receive through the kernel; a trashed fixture order sells it
     * on the item itself (combination 0), one line per entry of $lines; the
     * kernel deducts each line's $deducted as a deducting status would; only
     * then is a combination attached with a raw insert (combination():
     * published, inheriting the item's tracking, holding nothing), so the
     * product bears combinations while its own records, and the lines sold on
     * them, stay behind. Last, the item's figures are brought to the counting
     * rule through the kernel's repair (reconcile()), so the only condition
     * the shape carries is the one it is for: the product's own records count
     * in no figure, and the item reads 0/0 until its combination holds stock.
     *
     * With $placedTracked the lines keep the placement record the kernel takes
     * when the order is made, while the item is plain and tracks stock, so each
     * line is a stock claim by that record. Without it the lines end with no
     * record, as lines placed before those records existed do, and the kernel
     * judges each by its own history: an undeducted line is never recorded; a
     * deducted one is recorded, deducted (a deduction is taken from a stock
     * claim), and then loses its record (unplace()).
     *
     * @param float    $receive       Stock received on the item itself before anything is sold (0 = none).
     * @param int[]    $lines         One whole quantity per order line, each sold on the item itself.
     * @param float[]  $deducted      Per line, same index: what the kernel deducts on it before the combination
     *                                is attached (missing or 0 = nothing).
     * @param array    $itemColumns   Column overrides for the item (see item()). The item tracks stock while the
     *                                shape is staged, so manage_stock may only be 1; switch it afterwards with
     *                                setManageStock() if an arm needs to.
     * @param int|null $locationId    Where the stock is received (enabled, so the kernel deducts it there too);
     *                                null = the default location.
     * @param bool     $placedTracked Whether the lines keep their placement record (false = none, see above).
     *
     * @return array{item_id: int, combination_id: int, order_id: int, line_ids: int[]}
     *
     * @throws \InvalidArgumentException On no lines, a quantity that is not a whole number of units, a
     *                                   deduction below 0 or above its line's quantity, or a manage_stock
     *                                   other than 1 (nothing is written).
     * @throws \LogicException           When the kernel did not deduct a line as asked.
     *
     * @since  1.10.0
     */
    public function legacyParentShape(
        float $receive,
        array $lines,
        array $deducted,
        array $itemColumns = [],
        ?int $locationId = null,
        bool $placedTracked = true,
    ): array {
        $quantities = $this->lineQuantities(lines: $lines, deducted: $deducted, caller: 'legacyParentShape()');

        // An untracked item takes no deduction: the kernel would log the lines and move nothing.
        if (\array_key_exists('manage_stock', $itemColumns) && (int) $itemColumns['manage_stock'] !== 1) {
            throw new \InvalidArgumentException(
                'InventoryFixtures: legacyParentShape() stages a tracked item; switch its tracking afterwards with setManageStock().',
            );
        }

        $itemId = $this->item(columns: $itemColumns);

        if ($receive > 0.0) {
            $this->receive(itemId: $itemId, combinationId: null, quantity: $receive, locationId: $locationId);
        }

        $order = $this->order(lines: array_map(
            static fn (array $line): array => [
                'item_id'        => $itemId,
                'combination_id' => null,
                'quantity'       => $line['quantity'],
                'provenance'     => $placedTracked || $line['deducted'] > 0.0,
            ],
            $quantities,
        ));

        $deductions = [];
        $unrecord = [];

        foreach ($quantities as $index => $line) {
            $deductions[] = [
                'item_id'        => $itemId,
                'combination_id' => null,
                'line_id'        => $order['line_ids'][$index],
                'ordered'        => $line['quantity'],
                'quantity'       => $line['deducted'],
            ];

            if (!$placedTracked && $line['deducted'] > 0.0) {
                $unrecord[] = $order['line_ids'][$index];
            }
        }

        $this->deductLines(orderId: $order['order_id'], lines: $deductions);

        if ($unrecord !== []) {
            $this->unplace(lineIds: $unrecord);
        }

        $combinationId = $this->combination(itemId: $itemId, columns: []);
        $this->reconcile(itemId: $itemId);

        return [
            'item_id'        => $itemId,
            'combination_id' => $combinationId,
            'order_id'       => $order['order_id'],
            'line_ids'       => $order['line_ids'],
        ];
    }

    /**
     * An order line sold as a combination that no longer exists. A trashed
     * fixture order sells $quantity of the combination as its first line
     * (then $otherLines, in order); when $deducted is above 0 the combination
     * receives exactly that much through the kernel and the kernel deducts it
     * on the line, so its records end where they started and the line's net
     * deduction on it is $deducted; then the combination row is deleted
     * (dropCombinationRow(): its stock records, movements, reservations and
     * value links stay). No resolution is recorded for the line.
     *
     * With $placedTracked the line keeps the placement record the kernel takes
     * when the order is made, while the combination exists and tracks stock,
     * so the line is a stock claim by that record. Without it the line ends
     * with no record and the kernel judges it by its own history, as in
     * legacyParentShape(). The further lines follow their own entries.
     *
     * @param int      $itemId        A fixture item.
     * @param int      $combinationId One of its combinations; it tracks stock (its own flag, or the item's when it
     *                                inherits) when $deducted is above 0 or $placedTracked is true.
     * @param int      $quantity      The line's whole quantity.
     * @param float    $deducted      What the kernel deducts on the line before the row goes (0 = nothing).
     * @param array    $otherLines    Further lines of the same order, entries as order() takes them.
     * @param int|null $locationId    Where the deducted stock is received (enabled, so the kernel deducts it there
     *                                too); null = the default location.
     * @param bool     $placedTracked Whether the line keeps its placement record (false = none, see above).
     *
     * @return array{order_id: int, line_id: int, other_line_ids: int[], item_id: int, combination_id: int}
     *
     * @throws \InvalidArgumentException On an item or combination that is not this run's, a quantity that is
     *                                   not a whole number of units, a deduction outside 0..$quantity, or a
     *                                   deduction or a tracked placement on a combination that does not track
     *                                   stock (nothing is written).
     * @throws \LogicException           When the kernel did not deduct the line as asked.
     *
     * @since  1.10.0
     */
    public function vanishedCombinationLine(
        int $itemId,
        int $combinationId,
        int $quantity,
        float $deducted,
        array $otherLines = [],
        ?int $locationId = null,
        bool $placedTracked = true,
    ): array {
        $this->assertFixtureItem(itemId: $itemId);
        $this->assertCombinationOf(itemId: $itemId, combinationId: $combinationId);
        $this->lineQuantities(lines: [$quantity], deducted: [$deducted], caller: 'vanishedCombinationLine()');

        if ($deducted > 0.0 || $placedTracked) {
            // The kernel receives on and deducts from a tracked unit only, and records a stock claim only for one.
            $tracked = (int) $this->db->setQuery(
                'SELECT COALESCE(' . $this->db->quoteName('c.manage_stock') . ', ' . $this->db->quoteName('i.manage_stock') . ', 0)'
                . ' FROM ' . $this->db->quoteName('#__alfa_item_combinations', 'c')
                . ' JOIN ' . $this->db->quoteName('#__alfa_items', 'i') . ' ON ' . $this->db->quoteName('i.id') . ' = ' . $this->db->quoteName('c.item_id')
                . ' WHERE ' . $this->db->quoteName('c.id') . ' = ' . $combinationId,
            )->loadResult();

            if ($tracked !== 1) {
                throw new \InvalidArgumentException(
                    'InventoryFixtures: vanishedCombinationLine() deducts on, or places a stock claim on, a combination that tracks stock only; #'
                    . $combinationId . ' does not.',
                );
            }
        }

        $order = $this->order(lines: [
            ['item_id' => $itemId, 'combination_id' => $combinationId, 'quantity' => $quantity, 'provenance' => $placedTracked || $deducted > 0.0],
            ...array_values($otherLines),
        ]);
        $lineId = $order['line_ids'][0];

        if ($deducted > 0.0) {
            $this->receive(itemId: $itemId, combinationId: $combinationId, quantity: $deducted, locationId: $locationId);
            $this->deductLines(orderId: $order['order_id'], lines: [[
                'item_id'        => $itemId,
                'combination_id' => $combinationId,
                'line_id'        => $lineId,
                'ordered'        => (float) $quantity,
                'quantity'       => $deducted,
            ]]);

            if (!$placedTracked) {
                $this->unplace(lineIds: [$lineId]);
            }
        }

        $this->dropCombinationRow(combinationId: $combinationId);

        return [
            'order_id'       => $order['order_id'],
            'line_id'        => $lineId,
            'other_line_ids' => \array_slice($order['line_ids'], 1),
            'item_id'        => $itemId,
            'combination_id' => $combinationId,
        ];
    }

    // =========================================================================
    //  Raw integrity and history staging (fixture rows only)
    // =========================================================================

    /**
     * Write a fixture unit's stock projections directly, in either sign: the
     * one raw projection write in the tests tree. The kernel's ledger is not
     * touched, so the unit disagrees with it on purpose.
     *
     * @param int        $itemId        A fixture item.
     * @param int|null   $combinationId One of its combinations, or null for the item row.
     * @param float|null $stock         Physical projection (NULL only on the item row).
     * @param float|null $available     Salable projection (NULL only on the item row).
     *
     * @return void
     *
     * @throws \InvalidArgumentException On a unit that is not a fixture, or NULL on a combination.
     *
     * @since  1.10.0
     */
    public function corruptProjection(int $itemId, ?int $combinationId, ?float $stock, ?float $available): void
    {
        $this->assertFixtureItem(itemId: $itemId);

        if ($combinationId === null || $combinationId === 0) {
            $this->db->setQuery(
                'UPDATE ' . $this->db->quoteName('#__alfa_items')
                . ' SET ' . $this->db->quoteName('stock') . ' = ' . $this->number(value: $stock)
                . ', ' . $this->db->quoteName('available_quantity') . ' = ' . $this->number(value: $available)
                . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $itemId,
            )->execute();

            return;
        }

        if ($stock === null || $available === null) {
            throw new \InvalidArgumentException('InventoryFixtures: a combination\'s projections are never NULL.');
        }

        $this->assertCombinationOf(itemId: $itemId, combinationId: $combinationId);

        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__alfa_item_combinations')
            . ' SET ' . $this->db->quoteName('stock') . ' = ' . $this->number(value: $stock)
            . ', ' . $this->db->quoteName('available_quantity') . ' = ' . $this->number(value: $available)
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $combinationId
            . ' AND ' . $this->db->quoteName('item_id') . ' = ' . $itemId,
        )->execute();
    }

    /**
     * Write a fixture stock row's reserved quantity directly (no reservation).
     *
     * @param int   $stockRowId A stock row of a fixture item.
     * @param float $reserved   The reserved quantity.
     *
     * @return void
     *
     * @since  1.10.0
     */
    public function corruptReserved(int $stockRowId, float $reserved): void
    {
        $this->fixtureStockRow(stockRowId: $stockRowId);

        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__alfa_inventory_stock')
            . ' SET ' . $this->db->quoteName('reserved_quantity') . ' = ' . $this->number(value: $reserved)
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $stockRowId,
        )->execute();
    }

    /**
     * Delete a fixture stock row and keep its movements.
     *
     * @param int $stockRowId A stock row of a fixture item.
     *
     * @return void
     *
     * @since  1.10.0
     */
    public function dropStockRow(int $stockRowId): void
    {
        $this->fixtureStockRow(stockRowId: $stockRowId);

        $this->db->setQuery(
            'DELETE FROM ' . $this->db->quoteName('#__alfa_inventory_stock')
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $stockRowId,
        )->execute();
    }

    /**
     * Delete a fixture combination row and keep its stock rows, movements,
     * reservations and value links (a vanished unit).
     *
     * @param int $combinationId A combination of a fixture item.
     *
     * @return void
     *
     * @throws \InvalidArgumentException On a combination that does not belong to a fixture item.
     *
     * @since  1.10.0
     */
    public function dropCombinationRow(int $combinationId): void
    {
        $itemId = (int) $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('item_id') . ' FROM ' . $this->db->quoteName('#__alfa_item_combinations')
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $combinationId,
        )->loadResult();

        $this->assertFixtureItem(itemId: $itemId);
        $this->combinations[$combinationId] = $itemId;

        $this->db->setQuery(
            'DELETE FROM ' . $this->db->quoteName('#__alfa_item_combinations')
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $combinationId
            . ' AND ' . $this->db->quoteName('item_id') . ' = ' . $itemId,
        )->execute();
    }

    /**
     * Delete a fixture item's row and its name rows, and keep everything else
     * keyed by it: order lines, combinations, stock rows, movements,
     * reservations and memberships (a product that no longer exists while
     * order history still names it). The item stays this run's, so the
     * teardown still removes what is left of it.
     *
     * @param int $itemId A fixture item.
     *
     * @return void
     *
     * @throws \InvalidArgumentException On an item this run neither created nor adopted.
     * @throws \LogicException           When the row no longer carries this run's sku (nothing is deleted).
     *
     * @since  1.10.0
     */
    public function dropItemRow(int $itemId): void
    {
        $this->assertFixtureItem(itemId: $itemId);

        $sku = $this->items[$itemId] ?? $this->adoptedItems[$itemId];
        $current = $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('sku') . ' FROM ' . $this->db->quoteName('#__alfa_items') . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $itemId,
        )->loadResult();

        if ($current !== null && (string) $current !== $sku) {
            throw new \LogicException('InventoryFixtures: item #' . $itemId . ' no longer carries this run\'s sku; nothing was deleted.');
        }

        $this->touched();

        foreach ($this->languageTables(base: '#__alfa_items') as $table) {
            $this->db->setQuery(
                'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName('id_item') . ' = ' . $itemId,
            )->execute();
        }

        $this->db->setQuery(
            'DELETE FROM ' . $this->db->quoteName('#__alfa_items')
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $itemId
            . ' AND ' . $this->db->quoteName('sku') . ' = ' . $this->db->quote($sku),
        )->execute();
    }

    /**
     * Delete the placement records of fixture order lines and keep the lines:
     * a line placed before placement records existed, which the kernel judges
     * by its own reservations and deductions. The one delete of placement
     * records in the tests tree; every other record goes with its order line
     * (the database removes it).
     *
     * @param int[] $lineIds Lines of this run's fixture orders (order() and the shapes built on it).
     *
     * @return int The records deleted (a line without one counts nothing).
     *
     * @throws \InvalidArgumentException On no lines, or on a line that is not this run's (nothing is deleted).
     *
     * @since  1.10.0
     */
    public function unplace(array $lineIds): int
    {
        if ($lineIds === []) {
            throw new \InvalidArgumentException('InventoryFixtures: unplace() takes at least one order line.');
        }

        $ids = [];
        $foreign = [];

        foreach ($lineIds as $lineId) {
            if (\is_int($lineId) && isset($this->orderLines[$lineId])) {
                $ids[$lineId] = $lineId;
            } else {
                $foreign[] = match (true) {
                    \is_int($lineId)                        => '#' . $lineId,
                    \is_scalar($lineId) || $lineId === null => var_export($lineId, true),
                    default                                 => get_debug_type($lineId),
                };
            }
        }

        if ($foreign !== []) {
            throw new \InvalidArgumentException(
                'InventoryFixtures: unplace() takes the int ids of this run\'s fixture order lines; ' . implode(', ', $foreign)
                . ' is not one, so nothing was deleted.',
            );
        }

        $this->db->setQuery(
            'DELETE FROM ' . $this->db->quoteName('#__alfa_inventory_line_provenance')
            . ' WHERE ' . $this->db->quoteName('order_item_id') . ' IN (' . implode(',', $ids) . ')',
        )->execute();

        return (int) $this->db->getAffectedRows();
    }

    /**
     * Append a movement to a fixture unit without a command (no stock row
     * change, no operation row).
     *
     * @param int      $itemId        A fixture item.
     * @param int|null $combinationId Its combination, or null for the item.
     * @param int      $locationId    The location.
     * @param float    $quantity      Signed quantity change.
     * @param string   $movementType  receive | deduct | restore | adjust | ...
     * @param string   $sourceType    Source domain; 'order' and 'test_fixture' name a fixture order.
     * @param int      $sourceId      Source id.
     * @param int|null $lineId        A fixture order line, or null.
     *
     * @return int The movement id.
     *
     * @since  1.10.0
     */
    public function rawMovement(
        int $itemId,
        ?int $combinationId,
        int $locationId,
        float $quantity,
        string $movementType,
        string $sourceType,
        int $sourceId,
        ?int $lineId = null,
    ): int {
        $this->assertFixtureItem(itemId: $itemId);
        $this->assertOrderAnchor(sourceType: $sourceType, sourceId: $sourceId, lineId: $lineId);
        $this->touched();

        $this->db->setQuery(
            'INSERT INTO ' . $this->db->quoteName('#__alfa_inventory_movements')
            . ' (' . $this->db->quoteName('item_id') . ', ' . $this->db->quoteName('combination_id') . ', '
            . $this->db->quoteName('location_id') . ', ' . $this->db->quoteName('qty_change') . ', '
            . $this->db->quoteName('movement_type') . ', ' . $this->db->quoteName('source_type') . ', '
            . $this->db->quoteName('source_id') . ', ' . $this->db->quoteName('source_line_id') . ', '
            . $this->db->quoteName('operation_id') . ', ' . $this->db->quoteName('note') . ', '
            . $this->db->quoteName('created_by') . ', ' . $this->db->quoteName('created') . ')'
            . ' VALUES (' . $itemId . ', ' . (int) $combinationId . ', ' . $locationId . ', ' . $this->number(value: $quantity) . ', '
            . $this->db->quote($movementType) . ', ' . $this->db->quote($sourceType) . ', ' . $sourceId . ', '
            . ($lineId !== null && $lineId > 0 ? (string) $lineId : 'NULL') . ", '', " . $this->db->quote($this->token) . ', 0, '
            . $this->db->quote($this->now()) . ')',
        )->execute();

        return (int) $this->db->insertid();
    }

    /**
     * A stock row for a fixture unit with no history: any quantity, negative
     * allowed, reserved 0, no movement.
     *
     * @param int      $itemId        A fixture item.
     * @param int|null $combinationId Its combination (any id, gone or foreign included), or null.
     * @param int      $locationId    The location.
     * @param float    $quantity      Physical quantity.
     *
     * @return int The stock row id.
     *
     * @since  1.10.0
     */
    public function rawStockRow(int $itemId, ?int $combinationId, int $locationId, float $quantity): int
    {
        $this->assertFixtureItem(itemId: $itemId);
        $this->touched();
        $now = $this->db->quote($this->now());

        $this->db->setQuery(
            'INSERT INTO ' . $this->db->quoteName('#__alfa_inventory_stock')
            . ' (' . $this->db->quoteName('item_id') . ', ' . $this->db->quoteName('combination_id') . ', '
            . $this->db->quoteName('location_id') . ', ' . $this->db->quoteName('quantity') . ', '
            . $this->db->quoteName('reserved_quantity') . ', ' . $this->db->quoteName('created') . ', '
            . $this->db->quoteName('modified') . ')'
            . ' VALUES (' . $itemId . ', ' . (int) $combinationId . ', ' . $locationId . ', '
            . $this->number(value: $quantity) . ', 0, ' . $now . ', ' . $now . ')',
        )->execute();

        return (int) $this->db->insertid();
    }

    /**
     * A reservation row for a fixture unit written without a command: the
     * stock row's reserved quantity is not changed.
     *
     * @param int      $itemId        A fixture item.
     * @param int|null $combinationId Its combination, or null.
     * @param int      $locationId    The location.
     * @param float    $quantity      Reserved quantity.
     * @param string   $sourceType    Source domain; 'order' and 'test_fixture' name a fixture order.
     * @param int      $sourceId      Source id.
     * @param int|null $lineId        A fixture order line, or null.
     * @param string   $state         active | fulfilled | released | expired | cancelled.
     *
     * @return int The reservation id.
     *
     * @since  1.10.0
     */
    public function rawReservation(
        int $itemId,
        ?int $combinationId,
        int $locationId,
        float $quantity,
        string $sourceType,
        int $sourceId,
        ?int $lineId = null,
        string $state = 'active',
    ): int {
        $this->assertFixtureItem(itemId: $itemId);
        $this->assertOrderAnchor(sourceType: $sourceType, sourceId: $sourceId, lineId: $lineId);

        if (!\in_array($state, self::RESERVATION_STATES, true)) {
            throw new \InvalidArgumentException('InventoryFixtures: unknown reservation state "' . $state . '".');
        }

        $this->touched();
        $now = $this->db->quote($this->now());

        $this->db->setQuery(
            'INSERT INTO ' . $this->db->quoteName('#__alfa_inventory_reservations')
            . ' (' . $this->db->quoteName('item_id') . ', ' . $this->db->quoteName('combination_id') . ', '
            . $this->db->quoteName('location_id') . ', ' . $this->db->quoteName('quantity') . ', '
            . $this->db->quoteName('state') . ', ' . $this->db->quoteName('source_type') . ', '
            . $this->db->quoteName('source_id') . ', ' . $this->db->quoteName('source_line_id') . ', '
            . $this->db->quoteName('note') . ', ' . $this->db->quoteName('created') . ', '
            . $this->db->quoteName('created_by') . ', ' . $this->db->quoteName('modified') . ')'
            . ' VALUES (' . $itemId . ', ' . (int) $combinationId . ', ' . $locationId . ', ' . $this->number(value: $quantity) . ', '
            . $this->db->quote($state) . ', ' . $this->db->quote($sourceType) . ', ' . $sourceId . ', '
            . ($lineId !== null && $lineId > 0 ? (string) $lineId : 'NULL') . ', ' . $this->db->quote($this->token) . ', '
            . $now . ', 0, ' . $now . ')',
        )->execute();

        return (int) $this->db->insertid();
    }

    /**
     * Write a fixture item's or combination's stock-management flag directly,
     * without the kernel's transition (no opening, no propagation). No figure
     * moves: a combination that stops or starts counting for its parent
     * leaves the parent's figures out of step with the counting rule until
     * reconcile() brings them back.
     *
     * @param int      $itemId        A fixture item.
     * @param int|null $combinationId One of its combinations, or null for the item.
     * @param int|null $value         1, 0 or NULL.
     *
     * @return void
     *
     * @throws \InvalidArgumentException On a unit that is not a fixture or a value other than 0, 1, NULL.
     *
     * @since  1.10.0
     */
    public function setManageStock(int $itemId, ?int $combinationId, ?int $value): void
    {
        $this->assertFixtureItem(itemId: $itemId);

        if ($value !== null && $value !== 0 && $value !== 1) {
            throw new \InvalidArgumentException('InventoryFixtures: manage_stock is 0, 1 or NULL.');
        }

        $literal = $value === null ? 'NULL' : (string) $value;

        if ($combinationId === null || $combinationId === 0) {
            $this->db->setQuery(
                'UPDATE ' . $this->db->quoteName('#__alfa_items')
                . ' SET ' . $this->db->quoteName('manage_stock') . ' = ' . $literal
                . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $itemId,
            )->execute();

            return;
        }

        $this->assertCombinationOf(itemId: $itemId, combinationId: $combinationId);

        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__alfa_item_combinations')
            . ' SET ' . $this->db->quoteName('manage_stock') . ' = ' . $literal
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $combinationId
            . ' AND ' . $this->db->quoteName('item_id') . ' = ' . $itemId,
        )->execute();
    }

    // =========================================================================
    //  Adoption
    // =========================================================================

    /**
     * Register a row made by code under test so the teardown removes it.
     *
     * Accepted: #__alfa_items (sku starting 'INVFX-<token>-', see nextMarker());
     * #__alfa_item_combinations (of a fixture item); #__alfa_inventory_locations
     * (title starting 'INVFX-<token>-'); #__alfa_orders (this run's reference or
     * customer e-mail, and no row in a table of ORDER_DEPENDENTS, which the
     * teardown does not remove); #__alfa_inventory_operations (a row tied to
     * this run, see adoptOperation()).
     *
     * @param string $table The table, with the #__ prefix.
     * @param int    $id    The row id.
     *
     * @return void
     *
     * @throws \InvalidArgumentException On another table, a missing row, a row without this run's marker,
     *                                   an order holding payments, shipments, documents or similar rows,
     *                                   or an operation not tied to this run.
     *
     * @since  1.10.0
     */
    public function adopt(string $table, int $id): void
    {
        $prefix = $this->markerPrefix();

        switch ($table) {
            case '#__alfa_items':
                $sku = $this->readColumn(table: $table, column: 'sku', id: $id);

                if ($sku === null || !str_starts_with($sku, $prefix)) {
                    throw new \InvalidArgumentException('InventoryFixtures: item #' . $id . ' carries no "' . $prefix . '" sku.');
                }

                $this->adoptedItems[$id] = $sku;
                break;

            case '#__alfa_item_combinations':
                $itemId = (int) $this->readColumn(table: $table, column: 'item_id', id: $id);
                $this->assertFixtureItem(itemId: $itemId);
                $this->combinations[$id] = $itemId;
                break;

            case '#__alfa_inventory_locations':
                $title = $this->readColumn(table: $table, column: 'title', id: $id);

                if ($title === null || !str_starts_with($title, $prefix)) {
                    throw new \InvalidArgumentException('InventoryFixtures: location #' . $id . ' carries no "' . $prefix . '" title.');
                }

                $this->locations[$id] = $title;
                break;

            case '#__alfa_orders':
                $email = $this->readColumn(table: $table, column: 'customer_email', id: $id);
                $reference = (string) $this->readColumn(table: $table, column: 'reference', id: $id);

                if ($email !== $this->customerEmail() && !str_starts_with($reference, $this->referencePrefix())) {
                    throw new \InvalidArgumentException('InventoryFixtures: order #' . $id . ' is not marked for this run.');
                }

                $held = $this->orderDependents(orderIds: [$id]);

                if ($held !== []) {
                    throw new \InvalidArgumentException(
                        'InventoryFixtures: order #' . $id . ' holds rows in ' . implode(', ', array_keys($held))
                        . ', which the teardown does not remove; the suite owns that cleanup, so the order is not adopted.',
                    );
                }

                $this->orders[$id] = $reference;
                break;

            case '#__alfa_inventory_operations':
                $row = $this->operationRow(column: 'id', value: $id);

                if ($row === null || (string) $row->operation_id === '') {
                    throw new \InvalidArgumentException('InventoryFixtures: no operation row #' . $id . '.');
                }

                $this->assertRunOperation(row: $row);
                $this->operationIds[(string) $row->operation_id] = true;
                break;

            default:
                throw new \InvalidArgumentException('InventoryFixtures: adopt() does not take ' . $table . '.');
        }

        $this->touched();
    }

    /**
     * Register an operation row by its operation id (as a kernel command
     * returned it), for a command that left no ledger footprint. The row must
     * be tied to this run: its source names one of this run's orders, order
     * lines, items or locations (the same pairings the teardown uses), or it
     * carries this run's correlation, which context() gives every command it
     * is passed to.
     *
     * @param string $operationId The operation id.
     *
     * @return void
     *
     * @throws \InvalidArgumentException When no operation row carries it, or the row is not tied to this run.
     *
     * @since  1.10.0
     */
    public function adoptOperation(string $operationId): void
    {
        $row = $operationId === '' ? null : $this->operationRow(column: 'operation_id', value: $operationId);

        if ($row === null) {
            throw new \InvalidArgumentException('InventoryFixtures: no operation "' . $operationId . '".');
        }

        $this->assertRunOperation(row: $row);
        $this->operationIds[$operationId] = true;
        $this->touched();
    }

    // =========================================================================
    //  Teardown and residue
    // =========================================================================

    /**
     * Remove every row this run created or adopted. Idempotent and id-scoped;
     * each step stands on its own, and a teardown that did not complete is
     * retried in full by the next call (the shutdown one included).
     *
     * Order: close any open transaction; collect the operation
     * ids on fixture movements, reservations and integrity holds; delete
     * fixture reservations, movements, stock rows, integrity holds
     * and the fixture orders' obligations; delete fixture orders with every
     * revision of their line resolutions, their lines (the database removes
     * each line's placement record with it), line options and activity (an
     * order holding payments, documents or similar rows stays, is reported
     * and leaves the teardown incomplete), so no order history is left to
     * hold a product back; delete adopted items through the item model as a
     * Super User (the ledger is empty by then); delete fixture taxes,
     * discounts and coupons, each rule row before its scope and names, so no
     * rule is ever left without its category scope; delete the rows of
     * fixture items, combinations (archived ones included), categories,
     * fields, prices and locations, and every item-linked row; delete
     * operations by collected id, by this run's correlation and by explicit
     * pairing; clear the notifications of fixture units and orders.
     * Rows carrying this run's markers are included even when no adopt() call
     * recorded them. A no-op in any process other than the one that built the
     * helper (a forked worker's exit leaves the parent's fixtures alone).
     *
     * @return array<string, int> Rows removed per table (empty when there was nothing left).
     *
     * @since  1.10.0
     */
    public function teardown(): array
    {
        if ($this->torn || self::processId() !== $this->pid) {
            return [];
        }

        $this->removed = [];
        $this->tableList = null;
        $failed = false;

        $step = function (string $label, callable $work) use (&$failed): void {
            try {
                $work();
            } catch (\Throwable $e) {
                $failed = true;
                $this->note(message: 'teardown step "' . $label . '" did not complete: ' . $e->getMessage());
            }
        };

        $this->closeTransaction();

        $owned = null;
        $step('ownership', function () use (&$owned): void {
            $owned = $this->owned();
        });

        if ($owned === null) {
            return $this->removed;
        }

        foreach ($owned['excluded'] as $table => $ids) {
            $this->note(message: $table . ' #' . implode(', #', $ids) . ' no longer carry this run\'s marker; left untouched.');
        }

        $step('ledger references', fn () => $this->collectLedgerReferences(owned: $owned));
        $step('ledger', fn () => $this->sweepLedger(owned: $owned));
        $step('orders', fn () => $this->sweepOrders(owned: $owned));
        $step('adopted items', fn () => $this->deleteAdoptedItems(owned: $owned));
        $step('pricing rules', fn () => $this->sweepPricingRules(owned: $owned));
        $step('catalogue', fn () => $this->sweepCatalogue(owned: $owned));
        $step('categories', fn () => $this->sweepCategories(owned: $owned));
        $step('fields', fn () => $this->sweepFields(owned: $owned));
        $step('locations', fn () => $this->sweepLocations(owned: $owned));
        $step('operations', fn () => $this->sweepOperations(owned: $owned));
        $step('notifications', fn () => $this->sweepNotices(owned: $owned));

        // Derived state outside the fixture tables; a failure here leaves no row behind.
        $this->clearDerivedState(owned: $owned);

        $this->torn = !$failed;

        return $this->removed;
    }

    /**
     * What is left of this run: table => remaining ids (key values for tables
     * without an id), including orders, order lines, their placement records
     * and line resolutions (every revision), obligations, integrity holds,
     * operations and notifications, taxes, discounts and coupons with their
     * scope and name rows (and the carts and orders still holding a fixture
     * coupon), archived combinations also under "#__alfa_item_combinations
     * (archived)", plus "excluded <table>" for recorded ids whose row no
     * longer carries this run's marker. Empty when clean.
     *
     * @return array<string, array<int, int>>
     *
     * @throws \LogicException When a transaction is still open: residue is read after every
     *                         transaction has closed.
     *
     * @since  1.10.0
     */
    public function residue(): array
    {
        $depth = $this->driverDepth();

        if ($depth !== null && $depth > 0) {
            throw new \LogicException('InventoryFixtures: residue() is read after every transaction has closed.');
        }

        $this->tableList = null;
        $owned = $this->owned();
        $found = [];

        foreach ($this->residueQueries(owned: $owned) as $table => $sql) {
            $ids = array_values(array_unique(array_map('intval', $this->db->setQuery($sql)->loadColumn() ?: [])));

            if ($ids !== []) {
                sort($ids);
                $found[$table] = $ids;
            }
        }

        foreach ($owned['excluded'] as $table => $ids) {
            $found['excluded ' . $table] = $ids;
        }

        return $found;
    }

    // =========================================================================
    //  Teardown steps
    // =========================================================================

    /**
     * Roll back whatever transaction is open on the shared connection, so the
     * deletes that follow commit instead of dying with it at shutdown.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function closeTransaction(): void
    {
        $depth = $this->driverDepth();
        $this->inTransaction = false;
        $this->forgetTransactionScoped();

        if ($depth === 0) {
            return;
        }

        try {
            $this->db->transactionRollback();
            $this->realignDepth();
            $this->discardAnnounced();
        } catch (\Throwable $e) {
            // With the depth unknown there may simply be no transaction to roll back.
            if ($depth !== null) {
                $this->note(message: 'the open transaction could not be rolled back: ' . $e->getMessage());
            }
        }
    }

    /**
     * Operation ids written on fixture movements, reservations
     * and integrity holds (the command that began a hold and the repair that
     * ended it), and the cart lines holding fixture items, read before those
     * rows go.
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function collectLedgerReferences(array $owned): void
    {
        $items = $this->inList(ids: $owned['items']);

        if ($items === null) {
            return;
        }

        $sources = [
            '#__alfa_inventory_movements'       => ['operation_id'],
            '#__alfa_inventory_reservations'    => ['operation_id'],
            '#__alfa_inventory_integrity_holds' => ['operation_id', 'released_operation_id'],
        ];

        foreach ($sources as $table => $columns) {
            if (!$this->tableExists(table: $table)) {
                continue;
            }

            foreach ($columns as $column) {
                foreach ($this->db->setQuery(
                    'SELECT DISTINCT ' . $this->db->quoteName($column) . ' FROM ' . $this->db->quoteName($table)
                    . ' WHERE ' . $this->db->quoteName('item_id') . ' IN (' . $items . ')',
                )->loadColumn() ?: [] as $operationId) {
                    if ((string) $operationId !== '') {
                        $this->operationIds[(string) $operationId] = true;
                    }
                }
            }
        }

        foreach ($this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName('#__alfa_cart_items')
            . ' WHERE ' . $this->db->quoteName('id_item') . ' IN (' . $items . ')',
        )->loadColumn() ?: [] as $cartLineId) {
            $this->cartLines[(int) $cartLineId] = true;
        }
    }

    /**
     * Reservations, movements, stock rows and integrity holds (open or
     * released) of fixture items, and the stock-effect
     * obligations of fixture orders (an unapplied obligation is an inventory
     * claim that would block the adopted items' delete).
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function sweepLedger(array $owned): void
    {
        $items = $this->inList(ids: $owned['items']);

        if ($items !== null) {
            foreach (['#__alfa_inventory_reservations', '#__alfa_inventory_movements', '#__alfa_inventory_stock'] as $table) {
                $this->remove(
                    table: $table,
                    sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName('item_id') . ' IN (' . $items . ')',
                );
            }

            $this->removeIfTable(
                table: '#__alfa_inventory_integrity_holds',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_inventory_integrity_holds')
                    . ' WHERE ' . $this->db->quoteName('item_id') . ' IN (' . $items . ')',
            );
        }

        $outbox = $this->inList(ids: $owned['outbox']);

        if ($outbox !== null) {
            $this->remove(
                table: '#__alfa_inventory_effect_outbox',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_inventory_effect_outbox')
                    . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $outbox . ')',
            );
        }
    }

    /**
     * Adopted items through the item model, as a Super User, so everything the
     * model owns (cart lines, stored files, projections, translations, media,
     * field params, category caches) goes with them. Their projections are
     * first brought in line with the now empty ledger. A refusal or failure is
     * noted and the id-scoped deletes that follow cover the rows.
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function deleteAdoptedItems(array $owned): void
    {
        $adopted = $this->inList(ids: array_values(array_intersect($owned['items'], array_keys($this->adoptedItems))));

        if ($adopted === null) {
            return;
        }

        $present = array_map('intval', $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName('#__alfa_items')
            . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $adopted . ')',
        )->loadColumn() ?: []);

        if ($present === []) {
            return;
        }

        $this->zeroAdoptedProjections(itemIds: $present);

        try {
            $app = Factory::getApplication();
            $previous = $app->getIdentity();

            try {
                ShopChanges::actedAs($this->superUserId());
                $app->loadIdentity(new User($this->superUserId()));
                $model = $app->bootComponent('com_alfa')->getMVCFactory()->createModel('Item', 'Administrator', ['ignore_request' => true]);
                $pks = $present;

                if (!$model->delete($pks)) {
                    $reason = method_exists($model, 'getError') ? (string) $model->getError() : '';
                    $this->note(message: 'the item model refused to delete adopted items (' . $reason . '); removing them by id.');
                }
            } finally {
                $app->loadIdentity($previous);
            }
        } catch (\Throwable $e) {
            $this->note(message: 'the item model could not delete adopted items: ' . $e->getMessage() . '; removing them by id.');
        } finally {
            // A model that failed half-way must not leave the sweep inside its transaction.
            $this->closeTransaction();
        }

        $left = \count($this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName('#__alfa_items')
            . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $adopted . ')',
        )->loadColumn() ?: []);

        if (\count($present) > $left) {
            $this->removed['#__alfa_items'] = ($this->removed['#__alfa_items'] ?? 0) + \count($present) - $left;
        }
    }

    /**
     * Adopted items' projections set to the never-stocked state their emptied
     * ledger describes, so deleting them is not refused as a disagreement.
     *
     * @param int[] $itemIds Adopted items still present.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function zeroAdoptedProjections(array $itemIds): void
    {
        $items = $this->inList(ids: $itemIds);

        if ($items === null) {
            return;
        }

        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__alfa_items')
            . ' SET ' . $this->db->quoteName('stock') . ' = NULL, ' . $this->db->quoteName('available_quantity') . ' = NULL'
            . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $items . ')',
        )->execute();

        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName('#__alfa_item_combinations')
            . ' SET ' . $this->db->quoteName('stock') . ' = 0, ' . $this->db->quoteName('available_quantity') . ' = 0'
            . ' WHERE ' . $this->db->quoteName('item_id') . ' IN (' . $items . ')',
        )->execute();
    }

    /**
     * Fixture taxes, catalogue discounts and coupons. A tax or discount row
     * goes before its scope and name rows, so no rule is ever left published
     * without its category scope (a rule without one applies to every
     * product). A coupon goes with its name rows, the carts' holds on its code
     * and any condition or targeting rows production code gave it; an order
     * that froze it keeps its own copy (residue() reports such an order).
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function sweepPricingRules(array $owned): void
    {
        foreach (['taxes' => '#__alfa_taxes', 'discounts' => '#__alfa_discounts'] as $kind => $table) {
            $rules = $this->inList(ids: $owned[$kind]);

            if ($rules === null) {
                continue;
            }

            [$column, $scopes] = self::RULE_SCOPES[$table];

            $this->remove(
                table: $table,
                sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $rules . ')',
            );

            foreach ($scopes as $scope) {
                $this->removeIfTable(
                    table: $scope,
                    sql: 'DELETE FROM ' . $this->db->quoteName($scope) . ' WHERE ' . $this->db->quoteName($column) . ' IN (' . $rules . ')',
                );
            }

            $this->removeNameRows(base: $table, ids: $rules);
        }

        $coupons = $this->inList(ids: $owned['coupons']);

        if ($coupons === null) {
            return;
        }

        $codes = $this->quotedList(values: array_values(array_intersect_key($this->coupons, array_flip($owned['coupons']))));
        $groups = 'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName('#__alfa_cart_rule_groups')
            . ' WHERE ' . $this->db->quoteName('id_cart_rule') . ' IN (' . $coupons . ')';

        $this->remove(
            table: '#__alfa_cart_rules',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_cart_rules') . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $coupons . ')'
                . ' AND ' . $this->db->quoteName('code') . ' IN (' . $codes . ')',
        );
        $this->removeIfTable(
            table: '#__alfa_cart_coupons',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_cart_coupons') . ' WHERE ' . $this->db->quoteName('code') . ' IN (' . $codes . ')',
        );

        if ($this->tableExists(table: '#__alfa_cart_rule_groups')) {
            $this->removeIfTable(
                table: '#__alfa_cart_rule_condition_values',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_cart_rule_condition_values')
                    . ' WHERE ' . $this->db->quoteName('id_condition') . ' IN (SELECT ' . $this->db->quoteName('id')
                    . ' FROM ' . $this->db->quoteName('#__alfa_cart_rule_conditions') . ' WHERE ' . $this->db->quoteName('id_group') . ' IN (' . $groups . '))',
            );
            $this->removeIfTable(
                table: '#__alfa_cart_rule_conditions',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_cart_rule_conditions') . ' WHERE ' . $this->db->quoteName('id_group') . ' IN (' . $groups . ')',
            );
        }

        foreach (self::COUPON_LINKED as $table) {
            $this->removeIfTable(
                table: $table,
                sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName('id_cart_rule') . ' IN (' . $coupons . ')',
            );
        }

        $this->removeNameRows(base: '#__alfa_cart_rules', ids: $coupons);
    }

    /**
     * Fixture items, their combinations and every row keyed by either.
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function sweepCatalogue(array $owned): void
    {
        $combinations = $this->inList(ids: $owned['combinations']);

        if ($combinations !== null) {
            $this->remove(
                table: '#__alfa_item_combination_values',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_item_combination_values')
                    . ' WHERE ' . $this->db->quoteName('combination_id') . ' IN (' . $combinations . ')',
            );
            $this->removeIfTable(
                table: '#__alfa_media',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_media')
                    . ' WHERE ' . $this->db->quoteName('origin') . " = 'combination' AND " . $this->db->quoteName('item_id') . ' IN (' . $combinations . ')',
            );

            foreach ($this->languageTables(base: '#__alfa_item_combinations') as $table) {
                $this->remove(
                    table: $table,
                    sql: 'DELETE FROM ' . $this->db->quoteName($table)
                        . ' WHERE ' . $this->db->quoteName('id_item_combination') . ' IN (' . $combinations . ')',
                );
            }
        }

        $items = $this->inList(ids: $owned['items']);

        if ($items === null) {
            return;
        }

        $cartLines = $this->inList(ids: array_keys($this->cartLines));

        if ($cartLines !== null) {
            $this->removeIfTable(
                table: '#__alfa_cart_item_fields',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_cart_item_fields')
                    . ' WHERE ' . $this->db->quoteName('id_cart_item') . ' IN (' . $cartLines . ')',
            );
        }

        $this->remove(
            table: '#__alfa_cart_items',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_cart_items') . ' WHERE ' . $this->db->quoteName('id_item') . ' IN (' . $items . ')',
        );

        foreach (self::ITEM_LINKED as $table => $column) {
            $this->removeIfTable(
                table: $table,
                sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName($column) . ' IN (' . $items . ')',
            );
        }

        $this->removeIfTable(
            table: '#__alfa_media',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_media')
                . ' WHERE ' . $this->db->quoteName('origin') . " = 'item' AND " . $this->db->quoteName('item_id') . ' IN (' . $items . ')',
        );

        $this->remove(
            table: '#__alfa_item_combinations',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_item_combinations') . ' WHERE ' . $this->db->quoteName('item_id') . ' IN (' . $items . ')',
        );

        foreach ($this->languageTables(base: '#__alfa_items') as $table) {
            $this->remove(
                table: $table,
                sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName('id_item') . ' IN (' . $items . ')',
            );
        }

        $this->remove(
            table: '#__alfa_items',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_items') . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $items . ')'
                . ' AND (' . $this->db->quoteName('sku') . ' LIKE ' . $this->db->quote($this->likePrefix()) . ' OR '
                . $this->db->quoteName('sku') . ' IN (' . $this->quotedList(values: array_values($this->items + $this->adoptedItems)) . '))',
        );
    }

    /**
     * Fixture categories and every row keyed by them.
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function sweepCategories(array $owned): void
    {
        $categories = $this->inList(ids: $owned['categories']);

        if ($categories === null) {
            return;
        }

        foreach ([
            '#__alfa_items_categories'      => 'category_id',
            '#__alfa_item_field_categories' => 'category_id',
            '#__alfa_categories_usergroups' => 'category_id',
            '#__alfa_categories_users'      => 'category_id',
        ] as $table => $column) {
            $this->removeIfTable(
                table: $table,
                sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName($column) . ' IN (' . $categories . ')',
            );
        }

        $this->removeIfTable(
            table: '#__alfa_media',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_media')
                . ' WHERE ' . $this->db->quoteName('origin') . " = 'category' AND " . $this->db->quoteName('item_id') . ' IN (' . $categories . ')',
        );

        foreach ($this->languageTables(base: '#__alfa_categories') as $table) {
            $this->remove(
                table: $table,
                sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName('id_category') . ' IN (' . $categories . ')',
            );
        }

        $this->remove(
            table: '#__alfa_categories',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_categories') . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $categories . ')'
                . ' AND ' . $this->db->quoteName('meta_data') . ' = ' . $this->db->quote($this->categoryMarker()),
        );
    }

    /**
     * Fixture fields, their values and every row keyed by them.
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function sweepFields(array $owned): void
    {
        $values = $this->inList(ids: $owned['values']);

        if ($values !== null) {
            foreach ($this->languageTables(base: '#__alfa_item_field_values') as $table) {
                $this->remove(
                    table: $table,
                    sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName('id_item_field_value') . ' IN (' . $values . ')',
                );
            }

            $this->remove(
                table: '#__alfa_item_field_values',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_item_field_values') . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $values . ')',
            );
        }

        $fields = $this->inList(ids: $owned['fields']);

        if ($fields === null) {
            return;
        }

        $this->removeIfTable(
            table: '#__alfa_item_field_categories',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_item_field_categories')
                . ' WHERE ' . $this->db->quoteName('item_field_id') . ' IN (' . $fields . ')',
        );

        foreach ($this->languageTables(base: '#__alfa_item_fields') as $table) {
            $this->remove(
                table: $table,
                sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName('id_item_field') . ' IN (' . $fields . ')',
            );
        }

        $this->remove(
            table: '#__alfa_item_fields',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_item_fields') . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $fields . ')'
                . ' AND ' . $this->db->quoteName('params') . ' = ' . $this->db->quote($this->fieldMarker()),
        );
    }

    /**
     * Fixture locations that no stock row still names (a row of a real item
     * at a fixture location is not this run's to remove; the location stays
     * and residue() reports it).
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function sweepLocations(array $owned): void
    {
        $locations = $this->inList(ids: $owned['locations']);

        if ($locations === null) {
            return;
        }

        $this->remove(
            table: '#__alfa_inventory_locations',
            sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_inventory_locations')
                . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $locations . ')'
                . ' AND ' . $this->db->quoteName('title') . ' LIKE ' . $this->db->quote($this->likePrefix())
                . ' AND NOT EXISTS (SELECT 1 FROM ' . $this->db->quoteName('#__alfa_inventory_stock', 's')
                . ' WHERE ' . $this->db->quoteName('s.location_id') . ' = ' . $this->db->quoteName('#__alfa_inventory_locations.id') . ')',
        );
    }

    /**
     * Fixture orders, their line resolutions (every revision; recorded by the
     * inventory service, removed here before their lines), lines (the
     * database removes each line's placement record with it; the report
     * counts those records), line options, activity and obligations. An
     * order holding rows in a table of ORDER_DEPENDENTS (payments, shipments,
     * documents, ...) is left in place with its lines, their resolutions,
     * placement records, line options and activity, since deleting it would
     * orphan those rows; residue() reports it, and the teardown counts as
     * incomplete so the next call retries.
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @throws \RuntimeException When an order was left in place for its dependent rows.
     *
     * @since  1.10.0
     */
    private function sweepOrders(array $owned): void
    {
        $dependents = $this->orderDependents(orderIds: $owned['orders']);
        $held = array_values(array_unique(array_merge([], ...array_values($dependents))));
        $orders = $this->inList(ids: array_diff($owned['orders'], $held));
        $kept = $this->inList(ids: $held);
        $lines = $this->inList(ids: $owned['lines']);
        $outbox = $this->inList(ids: $owned['outbox']);

        if ($outbox !== null) {
            $this->remove(
                table: '#__alfa_inventory_effect_outbox',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_inventory_effect_outbox')
                    . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $outbox . ')',
            );
        }

        // Line resolutions go before their lines, found by line and by order (a line
        // production code added to a fixture order is known only through its order).
        $resolved = array_filter([
            $lines !== null ? $this->db->quoteName('order_item_id') . ' IN (' . $lines . ')' : null,
            $orders !== null ? $this->db->quoteName('order_id') . ' IN (' . $orders . ')' : null,
        ]);

        if ($resolved !== []) {
            $this->removeIfTable(
                table: '#__alfa_inventory_line_resolutions',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_inventory_line_resolutions')
                    . ' WHERE (' . implode(' OR ', $resolved) . ')'
                    . ($kept !== null ? ' AND ' . $this->db->quoteName('order_id') . ' NOT IN (' . $kept . ')' : ''),
            );
        }

        if ($lines !== null) {
            // A line's placement record goes with the line: the database removes it (foreign key), and a
            // kept order's lines keep theirs. The records are counted before and after, so the report
            // names exactly what went.
            $records = $this->tableExists(table: '#__alfa_inventory_line_provenance')
                ? 'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__alfa_inventory_line_provenance')
                    . ' WHERE ' . $this->db->quoteName('order_item_id') . ' IN (' . $lines . ')'
                : null;
            $placed = $records !== null ? (int) $this->db->setQuery($records)->loadResult() : 0;

            $this->remove(
                table: '#__alfa_order_items',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_order_items') . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $lines . ')'
                    . ($kept !== null ? ' AND ' . $this->db->quoteName('id_order') . ' NOT IN (' . $kept . ')' : ''),
            );

            $gone = $records !== null ? $placed - (int) $this->db->setQuery($records)->loadResult() : 0;

            if ($gone > 0) {
                $this->removed['#__alfa_inventory_line_provenance'] = ($this->removed['#__alfa_inventory_line_provenance'] ?? 0) + $gone;
            }
        }

        if ($orders !== null) {
            foreach (['#__alfa_order_item_fields' => 'id_order', '#__alfa_order_activity_log' => 'id_order'] as $table => $column) {
                $this->removeIfTable(
                    table: $table,
                    sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName($column) . ' IN (' . $orders . ')',
                );
            }

            // The work the orders' changes owed after their commit goes with the orders.
            $this->removeIfTable(
                table: '#__alfa_tasks',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_tasks') . ' WHERE ' . $this->db->quoteName('subject_type') . ' = '
                    . $this->db->quote('order') . ' AND ' . $this->db->quoteName('subject_id') . ' IN (' . $orders . ')',
            );

            $references = array_values(array_filter($this->orders, static fn (string $reference): bool => $reference !== ''));

            $this->remove(
                table: '#__alfa_orders',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_orders') . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $orders . ')'
                    . ' AND (' . $this->db->quoteName('customer_email') . ' = ' . $this->db->quote($this->customerEmail())
                    . ($references !== [] ? ' OR ' . $this->db->quoteName('reference') . ' IN (' . $this->quotedList(values: $references) . ')' : '')
                    . ')',
            );
        }

        if ($held !== []) {
            throw new \RuntimeException(
                'order #' . implode(', #', $held) . ' still holds rows in ' . implode(', ', array_keys($dependents))
                . ', which the teardown does not remove; left in place with its lines and retried by the next teardown.',
            );
        }
    }

    /**
     * Operation rows: by the ids collected from this run's commands and ledger
     * rows, and, for commands that leave no ledger footprint, by explicit
     * pairing of a source kind with ids of the same kind only (never an item
     * id against a location id).
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function sweepOperations(array $owned): void
    {
        foreach ($this->operationConditions(owned: $owned) as $condition) {
            $this->remove(
                table: '#__alfa_inventory_operations',
                sql: 'DELETE FROM ' . $this->db->quoteName('#__alfa_inventory_operations') . ' WHERE ' . $condition,
            );
        }
    }

    /**
     * Notifications of fixture units (low stock, backorder, integrity) and of
     * fixture orders (stock movement warnings). An integrity notice queued by
     * the kernel is flushed at shutdown, possibly after this teardown, so the
     * same keys are cleared once more at the very end of the run.
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function sweepNotices(array $owned): void
    {
        $keys = $this->noticeKeys(owned: $owned);
        $this->lastNoticeKeys = $keys;
        $quoted = $keys === [] ? null : $this->quotedList(values: $keys);

        $before = $quoted === null ? 0 : (int) $this->db->setQuery(
            'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__alfa_notifications')
            . ' WHERE ' . $this->db->quoteName('dedup_key') . ' IN (' . $quoted . ')',
        )->loadResult();

        foreach ($keys as $key) {
            NotificationHelper::clear(dedupKey: $key, hard: true);
        }

        if ($before > 0) {
            $this->removed['#__alfa_notifications'] = ($this->removed['#__alfa_notifications'] ?? 0) + $before;
        }

        if (!$this->lateClearRegistered && $keys !== []) {
            $this->lateClearRegistered = true;
            register_shutdown_function(function (): void {
                $this->clearLateNotices(again: true);
            });
        }
    }

    /**
     * Clear the last teardown's notification keys again. The first pass
     * queues a second one behind every shutdown function registered so far.
     * Like the teardown, only in the process that built the helper.
     *
     * @param bool $again Whether to queue one more pass.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function clearLateNotices(bool $again): void
    {
        if (self::processId() !== $this->pid) {
            return;
        }

        foreach ($this->lastNoticeKeys as $key) {
            try {
                NotificationHelper::clear(dedupKey: $key, hard: true);
            } catch (\Throwable) {
                return;
            }
        }

        if ($again) {
            register_shutdown_function(function (): void {
                $this->clearLateNotices(again: false);
            });
        }
    }

    /**
     * Projection rows and cached category trees derived from fixture items.
     * Best effort: a failure is noted and leaves no fixture row behind.
     *
     * @param array $owned The owned sets.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function clearDerivedState(array $owned): void
    {
        if ($owned['items'] === [] && $owned['categories'] === []) {
            return;
        }

        try {
            if ($owned['items'] !== []) {
                (new ProjectionManager())->deleteForItems(itemIds: $owned['items']);
            }

            CategoryHelper::clearCache();
        } catch (\Throwable $e) {
            $this->note(message: 'derived projections or category caches could not be cleared: ' . $e->getMessage());
        }
    }

    // =========================================================================
    //  Ownership
    // =========================================================================

    /**
     * The ids this run may remove, per kind. Rows carrying this run's markers
     * are adopted first (adoptMarkedRows()); a recorded id is then kept while
     * its row is absent or still carries this run's marker (a tax or discount
     * while its category scope names this run's categories and no other);
     * rows found through a kept parent (combinations of a fixture item, lines
     * and obligations of a fixture order) join them.
     *
     * @return array{items: int[], combinations: int[], categories: int[], fields: int[], values: int[],
     *               locations: int[], orders: int[], lines: int[], outbox: int[], taxes: int[], discounts: int[],
     *               coupons: int[], excluded: array<string, int[]>}
     *
     * @since  1.10.0
     */
    private function owned(): array
    {
        $this->adoptMarkedRows();

        $excluded = [];
        $prefix = $this->markerPrefix();

        $items = $this->keepOwned(
            table: '#__alfa_items',
            recorded: $this->items + $this->adoptedItems,
            columns: ['sku'],
            owns: static fn (object $row, string $sku): bool => (string) $row->sku === $sku || str_starts_with((string) $row->sku, $prefix),
            excluded: $excluded,
        );

        $combinations = $this->keepOwned(
            table: '#__alfa_item_combinations',
            recorded: $this->combinations,
            columns: ['item_id'],
            owns: static fn (object $row): bool => \in_array((int) $row->item_id, $items, true),
            excluded: $excluded,
        );
        $combinations = $this->withChildren(ids: $combinations, table: '#__alfa_item_combinations', parentColumn: 'item_id', parents: $items);

        $categories = $this->keepOwned(
            table: '#__alfa_categories',
            recorded: $this->categories,
            columns: ['meta_data'],
            owns: static fn (object $row, string $marker): bool => (string) $row->meta_data === $marker,
            excluded: $excluded,
        );

        $fields = $this->keepOwned(
            table: '#__alfa_item_fields',
            recorded: $this->fields,
            columns: ['params'],
            owns: static fn (object $row, string $marker): bool => (string) $row->params === $marker,
            excluded: $excluded,
        );

        $values = $this->keepOwned(
            table: '#__alfa_item_field_values',
            recorded: $this->values,
            columns: ['item_field_id'],
            owns: static fn (object $row): bool => \in_array((int) $row->item_field_id, $fields, true),
            excluded: $excluded,
        );
        $values = $this->withChildren(ids: $values, table: '#__alfa_item_field_values', parentColumn: 'item_field_id', parents: $fields);

        $locations = $this->keepOwned(
            table: '#__alfa_inventory_locations',
            recorded: $this->locations,
            columns: ['title'],
            owns: static fn (object $row, string $title): bool => (string) $row->title === $title || str_starts_with((string) $row->title, $prefix),
            excluded: $excluded,
        );

        $email = $this->customerEmail();
        $orders = $this->keepOwned(
            table: '#__alfa_orders',
            recorded: $this->orders,
            columns: ['reference', 'customer_email'],
            owns: static fn (object $row, string $reference): bool => (string) $row->customer_email === $email
                || ($reference !== '' && (string) $row->reference === $reference),
            excluded: $excluded,
        );

        $lines = $this->keepOwned(
            table: '#__alfa_order_items',
            recorded: $this->orderLines,
            columns: ['id_order'],
            owns: static fn (object $row): bool => \in_array((int) $row->id_order, $orders, true),
            excluded: $excluded,
        );
        $lines = $this->withChildren(ids: $lines, table: '#__alfa_order_items', parentColumn: 'id_order', parents: $orders);

        $outbox = $this->keepOwned(
            table: '#__alfa_inventory_effect_outbox',
            recorded: $this->outbox,
            columns: ['order_id'],
            owns: static fn (object $row): bool => \in_array((int) $row->order_id, $orders, true),
            excluded: $excluded,
        );
        $outbox = $this->withChildren(ids: $outbox, table: '#__alfa_inventory_effect_outbox', parentColumn: 'order_id', parents: $orders);

        $taxes = $this->keepScoped(table: '#__alfa_taxes', recorded: $this->taxes, categories: $categories, excluded: $excluded);
        $discounts = $this->keepScoped(table: '#__alfa_discounts', recorded: $this->discounts, categories: $categories, excluded: $excluded);

        $coupons = $this->keepOwned(
            table: '#__alfa_cart_rules',
            recorded: $this->coupons,
            columns: ['code'],
            owns: static fn (object $row, string $code): bool => (string) $row->code === $code,
            excluded: $excluded,
        );

        return [
            'items'        => $items,
            'combinations' => $combinations,
            'categories'   => $categories,
            'fields'       => $fields,
            'values'       => $values,
            'locations'    => $locations,
            'orders'       => $orders,
            'lines'        => $lines,
            'outbox'       => $outbox,
            'taxes'        => $taxes,
            'discounts'    => $discounts,
            'coupons'      => $coupons,
            'excluded'     => $excluded,
        ];
    }

    /**
     * Adopt the rows production code made with this run's markers and the
     * suite never adopted (a fatal between a save and its adopt() call, for
     * example): products whose sku and locations whose title start
     * 'INVFX-<token>-', and orders carrying this run's customer e-mail. The
     * token belongs to this run alone, so the marker decides ownership, never
     * an id range or recency. A row found here re-arms the teardown.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function adoptMarkedRows(): void
    {
        $prefix = $this->markerPrefix();
        $like = $this->db->quote($this->likePrefix());

        // LIKE follows the column collation; the marker comparison below is exact.
        foreach ($this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . ', ' . $this->db->quoteName('sku') . ' FROM ' . $this->db->quoteName('#__alfa_items')
            . ' WHERE ' . $this->db->quoteName('sku') . ' LIKE ' . $like,
        )->loadObjectList() ?: [] as $row) {
            $id = (int) $row->id;

            if (str_starts_with((string) $row->sku, $prefix) && !isset($this->items[$id]) && !isset($this->adoptedItems[$id])) {
                $this->adoptedItems[$id] = (string) $row->sku;
                $this->touched();
            }
        }

        foreach ($this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . ', ' . $this->db->quoteName('title') . ' FROM ' . $this->db->quoteName('#__alfa_inventory_locations')
            . ' WHERE ' . $this->db->quoteName('title') . ' LIKE ' . $like,
        )->loadObjectList() ?: [] as $row) {
            $id = (int) $row->id;

            if (str_starts_with((string) $row->title, $prefix) && !isset($this->locations[$id])) {
                $this->locations[$id] = (string) $row->title;
                $this->touched();
            }
        }

        $email = $this->customerEmail();

        foreach ($this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . ', ' . $this->db->quoteName('reference') . ', ' . $this->db->quoteName('customer_email')
            . ' FROM ' . $this->db->quoteName('#__alfa_orders')
            . ' WHERE ' . $this->db->quoteName('customer_email') . ' = ' . $this->db->quote($email),
        )->loadObjectList() ?: [] as $row) {
            $id = (int) $row->id;

            if ((string) $row->customer_email === $email && !isset($this->orders[$id])) {
                $this->orders[$id] = (string) ($row->reference ?? '');
                $this->touched();
            }
        }
    }

    /**
     * Recorded ids whose row is absent or passes the ownership test.
     *
     * @param string   $table    The table.
     * @param array    $recorded Recorded id => expected marker value.
     * @param string[] $columns  Columns the test reads.
     * @param callable $owns     fn (object $row, mixed $expected): bool.
     * @param array    $excluded Collects table => ids that failed the test.
     *
     * @return int[] The kept ids.
     *
     * @since  1.10.0
     */
    private function keepOwned(string $table, array $recorded, array $columns, callable $owns, array &$excluded): array
    {
        $list = $this->inList(ids: array_keys($recorded));

        if ($list === null) {
            return [];
        }

        $select = array_map(fn (string $column): string => $this->db->quoteName($column), array_merge(['id'], $columns));
        $rows = [];

        foreach ($this->db->setQuery(
            'SELECT ' . implode(', ', $select) . ' FROM ' . $this->db->quoteName($table)
            . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $list . ')',
        )->loadObjectList() ?: [] as $row) {
            $rows[(int) $row->id] = $row;
        }

        $kept = [];

        foreach ($recorded as $id => $expected) {
            $row = $rows[(int) $id] ?? null;

            if ($row === null || $owns($row, $expected)) {
                $kept[] = (int) $id;
                continue;
            }

            $excluded[$table][] = (int) $id;
        }

        return $kept;
    }

    /**
     * Kept ids plus the rows of a table that belong to kept parents.
     *
     * @param int[]  $ids          Kept ids of the table.
     * @param string $table        The table.
     * @param string $parentColumn Column naming the parent.
     * @param int[]  $parents      Kept parent ids.
     *
     * @return int[]
     *
     * @since  1.10.0
     */
    private function withChildren(array $ids, string $table, string $parentColumn, array $parents): array
    {
        $list = $this->inList(ids: $parents);

        if ($list !== null) {
            foreach ($this->db->setQuery(
                'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName($table)
                . ' WHERE ' . $this->db->quoteName($parentColumn) . ' IN (' . $list . ')',
            )->loadColumn() ?: [] as $id) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Recorded taxes or discounts that are this run's: the row is absent, or
     * its category scope names this run's categories and no other. A rule with
     * any other scope, or with none, prices products that are not this run's,
     * so it is never touched.
     *
     * @param string $table      '#__alfa_taxes' or '#__alfa_discounts'.
     * @param array  $recorded   Recorded rule id => the fixture category it was scoped to.
     * @param int[]  $categories This run's categories.
     * @param array  $excluded   Collects table => ids that are not this run's.
     *
     * @return int[] The kept ids.
     *
     * @since  1.10.0
     */
    private function keepScoped(string $table, array $recorded, array $categories, array &$excluded): array
    {
        $list = $this->inList(ids: array_keys($recorded));

        if ($list === null) {
            return [];
        }

        [$column, $scopes] = self::RULE_SCOPES[$table];

        $present = array_map('intval', $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $list . ')',
        )->loadColumn() ?: []);

        $scoped = [];

        foreach ($this->db->setQuery(
            'SELECT ' . $this->db->quoteName($column) . ' AS ' . $this->db->quoteName('rule_id') . ', ' . $this->db->quoteName('category_id')
            . ' FROM ' . $this->db->quoteName($scopes[0]) . ' WHERE ' . $this->db->quoteName($column) . ' IN (' . $list . ')',
        )->loadObjectList() ?: [] as $row) {
            $scoped[(int) $row->rule_id][] = (int) $row->category_id;
        }

        $kept = [];

        foreach (array_keys($recorded) as $id) {
            $scope = $scoped[(int) $id] ?? [];

            if (!\in_array((int) $id, $present, true) || ($scope !== [] && array_diff($scope, $categories) === [])) {
                $kept[] = (int) $id;
                continue;
            }

            $excluded[$table][] = (int) $id;
        }

        return $kept;
    }

    /**
     * The WHERE conditions naming this run's operation rows: this run's
     * correlation (context()), the recorded operation ids, and source pairings.
     *
     * @param array $owned The owned sets.
     *
     * @return string[]
     *
     * @since  1.10.0
     */
    private function operationConditions(array $owned): array
    {
        $conditions = [$this->db->quoteName('correlation_id') . ' = ' . $this->db->quote($this->runTag())];

        if ($this->operationIds !== []) {
            $conditions[] = $this->db->quoteName('operation_id') . ' IN (' . $this->quotedList(values: array_map('strval', array_keys($this->operationIds))) . ')';
        }

        $items = $this->inList(ids: $owned['items']);

        if ($items !== null) {
            $conditions[] = $this->db->quoteName('source_type') . ' IN (' . $this->quotedList(values: self::ITEM_SOURCES) . ')'
                . ' AND ' . $this->db->quoteName('source_id') . ' IN (' . $items . ')';
            $conditions[] = $this->db->quoteName('command') . ' IN (' . $this->quotedList(values: self::ITEM_COMMANDS) . ')'
                . ' AND ' . $this->db->quoteName('source_id') . ' IN (' . $items . ')';
        }

        $locations = $this->inList(ids: $owned['locations']);

        if ($locations !== null) {
            $conditions[] = '(' . $this->db->quoteName('source_type') . " = 'location' OR " . $this->db->quoteName('command') . " = 'location_state')"
                . ' AND ' . $this->db->quoteName('source_id') . ' IN (' . $locations . ')';
        }

        $orders = $this->inList(ids: $owned['orders']);

        if ($orders !== null) {
            $conditions[] = $this->db->quoteName('source_type') . ' IN (' . $this->quotedList(values: self::ORDER_SOURCES) . ')'
                . ' AND ' . $this->db->quoteName('source_id') . ' IN (' . $orders . ')';
        }

        $lines = $this->inList(ids: $owned['lines']);

        if ($lines !== null) {
            $conditions[] = $this->db->quoteName('source_type') . ' IN (' . $this->quotedList(values: self::ORDER_LINE_SOURCES) . ')'
                . ' AND ' . $this->db->quoteName('source_id') . ' IN (' . $lines . ')';
        }

        return $conditions;
    }

    /**
     * @param array $owned The owned sets.
     *
     * @return string[] Notification keys of fixture units and orders.
     *
     * @since  1.10.0
     */
    private function noticeKeys(array $owned): array
    {
        $keys = [];

        foreach ($owned['items'] as $id) {
            $keys[] = 'stock-low:item:' . $id;
            $keys[] = 'backorder:item:' . $id;
            $keys[] = 'stock-integrity:item:' . $id;
        }

        foreach ($owned['combinations'] as $id) {
            $keys[] = 'stock-low:combination:' . $id;
            $keys[] = 'backorder:combination:' . $id;
        }

        foreach ($owned['orders'] as $id) {
            $keys[] = InventoryEffectOutbox::orderNoticeKey(orderId: $id);
        }

        return $keys;
    }

    /**
     * One SELECT per table this run can write, each naming only this run's rows.
     *
     * @param array $owned The owned sets.
     *
     * @return array<string, string> table => SQL returning ids (or key values).
     *
     * @since  1.10.0
     */
    private function residueQueries(array $owned): array
    {
        $q = fn (string $name): string => $this->db->quoteName($name);
        $queries = [];
        $items = $this->inList(ids: $owned['items']);
        $combinations = $this->inList(ids: $owned['combinations']);
        $categories = $this->inList(ids: $owned['categories']);
        $fields = $this->inList(ids: $owned['fields']);
        $values = $this->inList(ids: $owned['values']);
        $locations = $this->inList(ids: $owned['locations']);
        $orders = $this->inList(ids: $owned['orders']);
        $lines = $this->inList(ids: $owned['lines']);
        $outbox = $this->inList(ids: $owned['outbox']);
        $cartLines = $this->inList(ids: array_keys($this->cartLines));

        if ($items !== null) {
            $queries['#__alfa_items'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_items') . ' WHERE ' . $q('id') . ' IN (' . $items . ')';
            $queries['#__alfa_item_combinations (by item)'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_item_combinations')
                . ' WHERE ' . $q('item_id') . ' IN (' . $items . ')';
            $queries['#__alfa_cart_items'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_cart_items') . ' WHERE ' . $q('id_item') . ' IN (' . $items . ')';

            foreach (self::ITEM_LINKED as $table => $column) {
                if ($this->tableExists(table: $table)) {
                    $queries[$table] = 'SELECT DISTINCT ' . $q($column) . ' FROM ' . $q($table) . ' WHERE ' . $q($column) . ' IN (' . $items . ')';
                }
            }

            foreach (['#__alfa_inventory_stock', '#__alfa_inventory_movements', '#__alfa_inventory_reservations'] as $table) {
                $queries[$table] = 'SELECT ' . $q('id') . ' FROM ' . $q($table) . ' WHERE ' . $q('item_id') . ' IN (' . $items . ')';
            }

            foreach ($this->languageTables(base: '#__alfa_items') as $table) {
                $queries[$this->shortName(table: $table)] = 'SELECT ' . $q('id_item') . ' FROM ' . $q($table) . ' WHERE ' . $q('id_item') . ' IN (' . $items . ')';
            }

            if ($this->tableExists(table: '#__alfa_media')) {
                $queries['#__alfa_media (item)'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_media')
                    . ' WHERE ' . $q('origin') . " = 'item' AND " . $q('item_id') . ' IN (' . $items . ')';
            }
        }

        if ($combinations !== null) {
            $queries['#__alfa_item_combinations'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_item_combinations') . ' WHERE ' . $q('id') . ' IN (' . $combinations . ')';
            // Named apart: an archived row is kept by production code as the stock identity of order history.
            $queries['#__alfa_item_combinations (archived)'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_item_combinations')
                . ' WHERE ' . $q('id') . ' IN (' . $combinations . ') AND ' . $q('state') . ' = ' . CombinationState::ARCHIVED;
            $queries['#__alfa_item_combination_values'] = 'SELECT DISTINCT ' . $q('combination_id') . ' FROM ' . $q('#__alfa_item_combination_values')
                . ' WHERE ' . $q('combination_id') . ' IN (' . $combinations . ')';

            foreach ($this->languageTables(base: '#__alfa_item_combinations') as $table) {
                $queries[$this->shortName(table: $table)] = 'SELECT ' . $q('id_item_combination') . ' FROM ' . $q($table)
                    . ' WHERE ' . $q('id_item_combination') . ' IN (' . $combinations . ')';
            }

            if ($this->tableExists(table: '#__alfa_media')) {
                $queries['#__alfa_media (combination)'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_media')
                    . ' WHERE ' . $q('origin') . " = 'combination' AND " . $q('item_id') . ' IN (' . $combinations . ')';
            }
        }

        if ($cartLines !== null && $this->tableExists(table: '#__alfa_cart_item_fields')) {
            $queries['#__alfa_cart_item_fields'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_cart_item_fields') . ' WHERE ' . $q('id_cart_item') . ' IN (' . $cartLines . ')';
        }

        if ($categories !== null) {
            $queries['#__alfa_categories'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_categories') . ' WHERE ' . $q('id') . ' IN (' . $categories . ')';

            foreach (['#__alfa_items_categories', '#__alfa_item_field_categories', '#__alfa_categories_usergroups', '#__alfa_categories_users'] as $table) {
                if ($this->tableExists(table: $table)) {
                    $queries[$table . ' (by category)'] = 'SELECT DISTINCT ' . $q('category_id') . ' FROM ' . $q($table) . ' WHERE ' . $q('category_id') . ' IN (' . $categories . ')';
                }
            }

            foreach ($this->languageTables(base: '#__alfa_categories') as $table) {
                $queries[$this->shortName(table: $table)] = 'SELECT ' . $q('id_category') . ' FROM ' . $q($table) . ' WHERE ' . $q('id_category') . ' IN (' . $categories . ')';
            }
        }

        if ($fields !== null) {
            $queries['#__alfa_item_fields'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_item_fields') . ' WHERE ' . $q('id') . ' IN (' . $fields . ')';
            $queries['#__alfa_item_field_categories (by field)'] = 'SELECT DISTINCT ' . $q('item_field_id') . ' FROM ' . $q('#__alfa_item_field_categories')
                . ' WHERE ' . $q('item_field_id') . ' IN (' . $fields . ')';

            foreach ($this->languageTables(base: '#__alfa_item_fields') as $table) {
                $queries[$this->shortName(table: $table)] = 'SELECT ' . $q('id_item_field') . ' FROM ' . $q($table) . ' WHERE ' . $q('id_item_field') . ' IN (' . $fields . ')';
            }
        }

        if ($values !== null) {
            $queries['#__alfa_item_field_values'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_item_field_values') . ' WHERE ' . $q('id') . ' IN (' . $values . ')';

            foreach ($this->languageTables(base: '#__alfa_item_field_values') as $table) {
                $queries[$this->shortName(table: $table)] = 'SELECT ' . $q('id_item_field_value') . ' FROM ' . $q($table)
                    . ' WHERE ' . $q('id_item_field_value') . ' IN (' . $values . ')';
            }
        }

        if ($locations !== null) {
            $queries['#__alfa_inventory_locations'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_inventory_locations') . ' WHERE ' . $q('id') . ' IN (' . $locations . ')';
        }

        $operations = $this->operationConditions(owned: $owned);

        if ($operations !== []) {
            $queries['#__alfa_inventory_operations'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_inventory_operations')
                . ' WHERE (' . implode(') OR (', $operations) . ')';
        }

        if ($orders !== null) {
            $queries['#__alfa_orders'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_orders') . ' WHERE ' . $q('id') . ' IN (' . $orders . ')';

            foreach (['#__alfa_order_item_fields', '#__alfa_order_activity_log'] as $table) {
                if ($this->tableExists(table: $table)) {
                    $queries[$table] = 'SELECT ' . $q('id') . ' FROM ' . $q($table) . ' WHERE ' . $q('id_order') . ' IN (' . $orders . ')';
                }
            }

            // The tasks of the orders, in any state: a task that has run stays in the queue as history of an order the
            // run deleted.
            $queries['#__alfa_tasks (by order)'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_tasks') . ' WHERE ' . $q('subject_type') . ' = '
                . $this->db->quote('order') . ' AND ' . $q('subject_id') . ' IN (' . $orders . ')';

            // Rows the teardown leaves (their order stays too), keyed by the order holding them.
            foreach (self::ORDER_DEPENDENTS as $table => [$column, $sourceType]) {
                if ($this->tableExists(table: $table)) {
                    $queries[$table . ' (by order)'] = $this->orderDependentSql(table: $table, column: $column, sourceType: $sourceType, orders: $orders);
                }
            }
        }

        if ($lines !== null) {
            $queries['#__alfa_order_items'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_order_items') . ' WHERE ' . $q('id') . ' IN (' . $lines . ')';
        }

        // By line and by order: once the lines are gone, an unrecorded line's resolution is known only by its order.
        $resolved = array_filter([
            $lines !== null ? $q('order_item_id') . ' IN (' . $lines . ')' : null,
            $orders !== null ? $q('order_id') . ' IN (' . $orders . ')' : null,
        ]);

        if ($resolved !== [] && $this->tableExists(table: '#__alfa_inventory_line_resolutions')) {
            $queries['#__alfa_inventory_line_resolutions'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_inventory_line_resolutions')
                . ' WHERE ' . implode(' OR ', $resolved);
        }

        // Placement records the same way: by line, and by order once the lines are gone.
        if ($resolved !== [] && $this->tableExists(table: '#__alfa_inventory_line_provenance')) {
            $queries['#__alfa_inventory_line_provenance'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_inventory_line_provenance')
                . ' WHERE ' . implode(' OR ', $resolved);
        }

        if ($items !== null && $this->tableExists(table: '#__alfa_inventory_integrity_holds')) {
            $queries['#__alfa_inventory_integrity_holds'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_inventory_integrity_holds')
                . ' WHERE ' . $q('item_id') . ' IN (' . $items . ')';
        }

        if ($outbox !== null) {
            $queries['#__alfa_inventory_effect_outbox'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_inventory_effect_outbox') . ' WHERE ' . $q('id') . ' IN (' . $outbox . ')';
        }

        $queries += $this->pricingRuleResidueQueries(owned: $owned);

        $keys = $this->noticeKeys(owned: $owned);

        if ($keys !== []) {
            $queries['#__alfa_notifications'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_notifications')
                . ' WHERE ' . $q('dedup_key') . ' IN (' . $this->quotedList(values: $keys) . ')';
        }

        return $queries;
    }

    /**
     * The residue SELECTs of this run's taxes, discounts and coupons: the rule
     * rows with their scope and name rows, a coupon's condition and targeting
     * rows, the carts still holding its code and the orders that froze it.
     *
     * @param array $owned The owned sets.
     *
     * @return array<string, string> table => SQL returning ids (or key values).
     *
     * @since  1.10.0
     */
    private function pricingRuleResidueQueries(array $owned): array
    {
        $q = fn (string $name): string => $this->db->quoteName($name);
        $queries = [];

        foreach (['taxes' => '#__alfa_taxes', 'discounts' => '#__alfa_discounts'] as $kind => $table) {
            $rules = $this->inList(ids: $owned[$kind]);

            if ($rules === null) {
                continue;
            }

            [$column, $scopes] = self::RULE_SCOPES[$table];
            $queries[$table] = 'SELECT ' . $q('id') . ' FROM ' . $q($table) . ' WHERE ' . $q('id') . ' IN (' . $rules . ')';

            foreach ($scopes as $scope) {
                if ($this->tableExists(table: $scope)) {
                    $queries[$scope] = 'SELECT DISTINCT ' . $q($column) . ' FROM ' . $q($scope) . ' WHERE ' . $q($column) . ' IN (' . $rules . ')';
                }
            }

            foreach ($this->languageTables(base: $table) as $languageTable) {
                $key = self::LANGUAGE_TABLES[$table];
                $queries[$this->shortName(table: $languageTable)] = 'SELECT ' . $q($key) . ' FROM ' . $q($languageTable)
                    . ' WHERE ' . $q($key) . ' IN (' . $rules . ')';
            }
        }

        $coupons = $this->inList(ids: $owned['coupons']);

        if ($coupons === null) {
            return $queries;
        }

        $codes = $this->quotedList(values: array_values(array_intersect_key($this->coupons, array_flip($owned['coupons']))));
        $queries['#__alfa_cart_rules'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_cart_rules') . ' WHERE ' . $q('id') . ' IN (' . $coupons . ')';

        foreach (self::COUPON_LINKED as $table) {
            if ($this->tableExists(table: $table)) {
                $queries[$table] = 'SELECT DISTINCT ' . $q('id_cart_rule') . ' FROM ' . $q($table) . ' WHERE ' . $q('id_cart_rule') . ' IN (' . $coupons . ')';
            }
        }

        if ($this->tableExists(table: '#__alfa_cart_rule_groups') && $this->tableExists(table: '#__alfa_cart_rule_conditions')) {
            $queries['#__alfa_cart_rule_conditions (by coupon)'] = 'SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_cart_rule_conditions')
                . ' WHERE ' . $q('id_group') . ' IN (SELECT ' . $q('id') . ' FROM ' . $q('#__alfa_cart_rule_groups')
                . ' WHERE ' . $q('id_cart_rule') . ' IN (' . $coupons . '))';
        }

        foreach ($this->languageTables(base: '#__alfa_cart_rules') as $languageTable) {
            $queries[$this->shortName(table: $languageTable)] = 'SELECT ' . $q('id_cart_rule') . ' FROM ' . $q($languageTable)
                . ' WHERE ' . $q('id_cart_rule') . ' IN (' . $coupons . ')';
        }

        if ($this->tableExists(table: '#__alfa_cart_coupons')) {
            $queries['#__alfa_cart_coupons (by code)'] = 'SELECT ' . $q('id_cart') . ' FROM ' . $q('#__alfa_cart_coupons') . ' WHERE ' . $q('code') . ' IN (' . $codes . ')';
        }

        // An order that froze a fixture coupon keeps its copy; its order is reported, never removed here.
        if ($this->tableExists(table: '#__alfa_order_cart_rule')) {
            $queries['#__alfa_order_cart_rule (by coupon)'] = 'SELECT DISTINCT ' . $q('id_order') . ' FROM ' . $q('#__alfa_order_cart_rule')
                . ' WHERE ' . $q('id_cart_rule') . ' IN (' . $coupons . ')';
        }

        return $queries;
    }

    // =========================================================================
    //  Guards
    // =========================================================================

    /**
     * @param int $itemId The item.
     *
     * @return void
     *
     * @throws \InvalidArgumentException When this run neither created nor adopted it.
     *
     * @since  1.10.0
     */
    private function assertFixtureItem(int $itemId): void
    {
        if (!isset($this->items[$itemId]) && !isset($this->adoptedItems[$itemId])) {
            throw new \InvalidArgumentException('InventoryFixtures: item #' . $itemId . ' is not a fixture of this run.');
        }
    }

    /**
     * @param int $itemId        A fixture item.
     * @param int $combinationId The combination.
     *
     * @return void
     *
     * @throws \InvalidArgumentException When the combination row is missing or belongs to another item.
     *
     * @since  1.10.0
     */
    private function assertCombinationOf(int $itemId, int $combinationId): void
    {
        $owner = (int) $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('item_id') . ' FROM ' . $this->db->quoteName('#__alfa_item_combinations')
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $combinationId,
        )->loadResult();

        if ($owner !== $itemId) {
            throw new \InvalidArgumentException(
                'InventoryFixtures: combination #' . $combinationId . ' is not a combination of fixture item #' . $itemId . '.',
            );
        }
    }

    /**
     * A source naming an order must name one of this run's orders, and a line
     * must be one of this run's lines, so no command a suite runs on a staged
     * row can reach a real order.
     *
     * @param string   $sourceType The source type.
     * @param int      $sourceId   The source id.
     * @param int|null $lineId     The line, or null.
     *
     * @return void
     *
     * @throws \InvalidArgumentException On a real order or line.
     *
     * @since  1.10.0
     */
    private function assertOrderAnchor(string $sourceType, int $sourceId, ?int $lineId): void
    {
        if (\in_array($sourceType, self::ORDER_SOURCES, true) && !isset($this->orders[$sourceId])) {
            throw new \InvalidArgumentException(
                'InventoryFixtures: a "' . $sourceType . '" source names a fixture order (see order()); #' . $sourceId . ' is not one.',
            );
        }

        if ($lineId !== null && $lineId > 0 && !isset($this->orderLines[$lineId])) {
            throw new \InvalidArgumentException('InventoryFixtures: line #' . $lineId . ' is not a fixture order line.');
        }
    }

    /**
     * @param int $stockRowId The stock row.
     *
     * @return void
     *
     * @throws \InvalidArgumentException When the row is missing or holds a unit of another item.
     *
     * @since  1.10.0
     */
    private function fixtureStockRow(int $stockRowId): void
    {
        $itemId = (int) $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('item_id') . ' FROM ' . $this->db->quoteName('#__alfa_inventory_stock')
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $stockRowId,
        )->loadResult();

        if ($itemId === 0) {
            throw new \InvalidArgumentException('InventoryFixtures: no stock row #' . $stockRowId . '.');
        }

        $this->assertFixtureItem(itemId: $itemId);
    }

    /**
     * @param int    $state The state asked for.
     * @param string $what  What would be live.
     *
     * @return void
     *
     * @throws \LogicException When state 1 is asked for outside the fixture transaction, or after
     *                         that transaction was ended underneath. Disabling (state 0) is always
     *                         allowed: it only takes a fixture out of the shop.
     *
     * @since  1.10.0
     */
    private function assertNotLive(int $state, string $what): void
    {
        if ($state !== 1) {
            return;
        }

        $this->assertTransactionAlive();

        if (!$this->inTransaction) {
            throw new \LogicException(
                'InventoryFixtures: an ' . $what . ' is created only inside begin(); committed it would be live on the shop.',
            );
        }
    }

    /**
     * @param string $command The command asking.
     *
     * @return void
     *
     * @throws \LogicException When the fixture transaction is not open.
     *
     * @since  1.10.0
     */
    private function assertOpenTransaction(string $command): void
    {
        if (!$this->inTransaction) {
            throw new \LogicException('InventoryFixtures: ' . $command . ' without begin().');
        }
    }

    /**
     * Detect a fixture transaction ended underneath: a non-savepoint
     * transaction started inside begin() (a projection sync, for example)
     * commits it, and the connection then runs in autocommit, so a write that
     * is safe only inside begin() would be committed at once. The helper then
     * leaves the transaction state; what was written before is committed and
     * the teardown removes it.
     *
     * @return void
     *
     * @throws \LogicException When the fixture transaction was ended underneath.
     *
     * @since  1.10.0
     */
    private function assertTransactionAlive(): void
    {
        if (!$this->inTransaction || $this->driverDepth() !== 0) {
            return;
        }

        $this->inTransaction = false;
        $this->forgetTransactionScoped();

        throw new \LogicException(self::ENDED_UNDERNEATH);
    }

    /**
     * An operation row may be adopted only when it is tied to this run: its
     * source names one of this run's orders, order lines, items or locations
     * (the same pairings the teardown uses), or it carries this run's
     * correlation.
     *
     * @param object $row The operation row (operation_id, command, source_type, source_id, correlation_id).
     *
     * @return void
     *
     * @throws \InvalidArgumentException When the row is not tied to this run.
     *
     * @since  1.10.0
     */
    private function assertRunOperation(object $row): void
    {
        $sourceType = (string) $row->source_type;
        $command = (string) $row->command;
        $sourceId = (int) $row->source_id;

        $tied = (string) $row->correlation_id === $this->runTag()
            || (\in_array($sourceType, self::ORDER_SOURCES, true) && isset($this->orders[$sourceId]))
            || (\in_array($sourceType, self::ORDER_LINE_SOURCES, true) && isset($this->orderLines[$sourceId]))
            || ((\in_array($sourceType, self::ITEM_SOURCES, true) || \in_array($command, self::ITEM_COMMANDS, true))
                && (isset($this->items[$sourceId]) || isset($this->adoptedItems[$sourceId])))
            || (($sourceType === 'location' || $command === 'location_state') && isset($this->locations[$sourceId]));

        if (!$tied) {
            throw new \InvalidArgumentException(
                'InventoryFixtures: operation "' . $row->operation_id . '" (' . $command . ', ' . $sourceType . ' #' . $sourceId
                . ') names no row of this run and carries no correlation of this run; pass context() to the command.',
            );
        }
    }

    /**
     * @param array    $columns The caller's columns.
     * @param string[] $keys    Keys the caller may not set.
     * @param string   $caller  The method, for the message.
     *
     * @return void
     *
     * @throws \InvalidArgumentException When a refused key is present.
     *
     * @since  1.10.0
     */
    private function refuseKeys(array $columns, array $keys, string $caller): void
    {
        $refused = array_values(array_intersect(array_keys($columns), $keys));

        if ($refused !== []) {
            throw new \InvalidArgumentException(
                'InventoryFixtures: ' . $caller . ' does not take ' . implode(', ', $refused)
                . '; stock figures come from receive()/adjust() or, for a staged defect, corruptProjection().',
            );
        }
    }

    /**
     * @param mixed  $value  The sku asked for.
     * @param string $caller The method, for the message.
     *
     * @return string The sku.
     *
     * @throws \InvalidArgumentException On an empty sku: it is the row's ownership marker.
     *
     * @since  1.10.0
     */
    private function requireSku(mixed $value, string $caller): string
    {
        $sku = (string) $value;

        if (trim($sku) === '') {
            throw new \InvalidArgumentException('InventoryFixtures: ' . $caller . ' needs a non-empty sku.');
        }

        return $sku;
    }

    /**
     * A fixture tax or discount is scoped to a category this helper made, so
     * it can price nothing but fixture products, and has a rate the pricing
     * applies (it skips a rate of 0, which would let the shop's own rules
     * price the fixture products instead).
     *
     * @param float  $value      The rate.
     * @param string $name       The name.
     * @param int    $categoryId The category asked for.
     * @param string $caller     The method, for the message.
     *
     * @return void
     *
     * @throws \InvalidArgumentException On a category this helper did not make, a rate that is not a finite
     *                                   number above 0, or an empty name.
     *
     * @since  1.10.0
     */
    private function assertRuleInput(float $value, string $name, int $categoryId, string $caller): void
    {
        if (!isset($this->categories[$categoryId])) {
            throw new \InvalidArgumentException(
                'InventoryFixtures: ' . $caller . ' is scoped to a fixture category; category #' . $categoryId . ' is not one.',
            );
        }

        if (!is_finite($value) || $value <= 0.0) {
            throw new \InvalidArgumentException('InventoryFixtures: ' . $caller . ' takes a rate above 0.');
        }

        if (trim($name) === '') {
            throw new \InvalidArgumentException('InventoryFixtures: ' . $caller . ' takes a name.');
        }
    }

    /**
     * Fixture locations still enabled, fixture categories still published,
     * fixture orders out of the trash (orderStatusKind(), or production code
     * saving a fixture order), and stock-effect obligations of fixture orders
     * a drain could claim (pending or failed, or claimed at a real time, which
     * turns claimable once stale), whoever wrote them: the helper, or
     * production code enqueuing for a fixture order.
     *
     * @return string[] One entry per kind, empty when nothing would be live.
     *
     * @since  1.10.0
     */
    private function visibleFixtures(): array
    {
        $visible = [];

        foreach (['#__alfa_inventory_locations' => $this->locations, '#__alfa_categories' => $this->categories] as $table => $recorded) {
            $list = $this->inList(ids: array_keys($recorded));

            if ($list === null) {
                continue;
            }

            $ids = $this->db->setQuery(
                'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName($table)
                . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $list . ') AND ' . $this->db->quoteName('state') . ' = 1',
            )->loadColumn() ?: [];

            if ($ids !== []) {
                $visible[] = $table . ' #' . implode(', #', $ids);
            }
        }

        $orders = $this->inList(ids: array_keys($this->orders));

        if ($orders !== null) {
            // Open, completed or cancelled wherever an order's state decides it; trashed is -2.
            $ids = $this->db->setQuery(
                'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName('#__alfa_orders')
                . ' WHERE ' . $this->db->quoteName('id') . ' IN (' . $orders . ')'
                . ' AND COALESCE(' . $this->db->quoteName('state') . ', 1) <> -2',
            )->loadColumn() ?: [];

            if ($ids !== []) {
                $visible[] = '#__alfa_orders #' . implode(', #', $ids);
            }
        }

        $outbox = $this->inList(ids: array_keys($this->outbox));
        $scope = array_filter([
            $orders !== null ? $this->db->quoteName('order_id') . ' IN (' . $orders . ')' : null,
            $outbox !== null ? $this->db->quoteName('id') . ' IN (' . $outbox . ')' : null,
        ]);

        if ($scope !== []) {
            $ids = $this->db->setQuery(
                'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName('#__alfa_inventory_effect_outbox')
                . ' WHERE (' . implode(' OR ', $scope) . ')'
                . ' AND (' . $this->db->quoteName('status') . ' IN (' . $this->quotedList(values: self::OUTBOX_STATUSES_CLAIMABLE) . ')'
                . ' OR (' . $this->db->quoteName('status') . " = 'claimed' AND "
                . $this->db->quoteName('claimed_at') . ' < ' . $this->db->quote(self::NEVER_CLAIMABLE_AT) . '))',
            )->loadColumn() ?: [];

            if ($ids !== []) {
                $visible[] = '#__alfa_inventory_effect_outbox #' . implode(', #', $ids);
            }
        }

        return $visible;
    }

    // =========================================================================
    //  Writers and readers
    // =========================================================================

    /**
     * INSERT one row with explicit NULLs (the framework's insertObject skips
     * NULL values and unknown columns, which would let a default or a typo
     * through silently).
     *
     * @param string $table  The table (#__ prefix or real name).
     * @param array  $values Column => value.
     *
     * @return int The new id (0 for a table without one).
     *
     * @throws \InvalidArgumentException On an unknown column.
     *
     * @since  1.10.0
     */
    private function insertRow(string $table, array $values): int
    {
        $unknown = array_diff(array_keys($values), $this->columnsOf(table: $table));

        if ($unknown !== []) {
            throw new \InvalidArgumentException('InventoryFixtures: ' . $table . ' has no column ' . implode(', ', $unknown) . '.');
        }

        $columns = [];
        $literals = [];

        foreach ($values as $column => $value) {
            $columns[] = $this->db->quoteName((string) $column);
            $literals[] = $this->literal(value: $value);
        }

        $this->db->setQuery(
            'INSERT INTO ' . $this->db->quoteName($table) . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $literals) . ')',
        )->execute();

        return (int) $this->db->insertid();
    }

    /**
     * One outbox row of a fixture order under the fixture source.
     *
     * @param int    $orderId A fixture order.
     * @param string $status  The status.
     *
     * @return int The outbox row id.
     *
     * @throws \LogicException When the order already carries a fixture obligation (one per source).
     *
     * @since  1.10.0
     */
    private function outboxRow(int $orderId, string $status): int
    {
        $present = (int) $this->db->setQuery(
            'SELECT COUNT(*) FROM ' . $this->db->quoteName('#__alfa_inventory_effect_outbox')
            . ' WHERE ' . $this->db->quoteName('source_type') . ' = ' . $this->db->quote(self::SOURCE_TYPE)
            . ' AND ' . $this->db->quoteName('source_id') . ' = ' . $orderId,
        )->loadResult();

        if ($present > 0) {
            throw new \LogicException('InventoryFixtures: order #' . $orderId . ' already carries a fixture obligation.');
        }

        $claimed = $status === 'claimed';
        $now = $this->db->quote($this->now());

        $this->db->setQuery(
            'INSERT INTO ' . $this->db->quoteName('#__alfa_inventory_effect_outbox')
            . ' (' . $this->db->quoteName('source_type') . ', ' . $this->db->quoteName('source_id') . ', '
            . $this->db->quoteName('order_id') . ', ' . $this->db->quoteName('payload') . ', '
            . $this->db->quoteName('status') . ', ' . $this->db->quoteName('attempts') . ', '
            . $this->db->quoteName('claim_token') . ', ' . $this->db->quoteName('claimed_at') . ', '
            . $this->db->quoteName('last_error') . ', ' . $this->db->quoteName('created') . ', '
            . $this->db->quoteName('modified') . ')'
            . ' VALUES (' . $this->db->quote(self::SOURCE_TYPE) . ', ' . $orderId . ', ' . $orderId . ", '', "
            . $this->db->quote($status) . ', 0, '
            . ($claimed ? $this->db->quote($this->runTag()) : 'NULL') . ', '
            . ($claimed ? $this->db->quote(self::NEVER_CLAIMABLE_AT) : 'NULL') . ', '
            . (\in_array($status, ['failed', 'refused'], true) ? $this->db->quote(self::MARKER . ' staged obligation') : "''") . ', '
            . $now . ', ' . $now . ')',
        )->execute();

        $outboxId = (int) $this->db->insertid();
        $this->outbox[$outboxId] = $orderId;
        $this->touched();

        return $outboxId;
    }

    /**
     * Validate the lines of an order-history shape: at least one, each a whole
     * number of units, each deduction between 0 and its line's quantity.
     *
     * @param array  $lines    One quantity per line.
     * @param array  $deducted Per line, same index: the deduction (missing = 0).
     * @param string $caller   The method, for the message.
     *
     * @return array<int, array{quantity: int, deducted: float}> Per line, in order.
     *
     * @throws \InvalidArgumentException On no lines, more deductions than lines, a quantity that is not a
     *                                   whole number of units, or a deduction outside 0..its quantity.
     *
     * @since  1.10.0
     */
    private function lineQuantities(array $lines, array $deducted, string $caller): array
    {
        $lines = array_values($lines);
        $deducted = array_values($deducted);

        if ($lines === [] || \count($deducted) > \count($lines)) {
            throw new \InvalidArgumentException('InventoryFixtures: ' . $caller . ' takes at least one line and no more deductions than lines.');
        }

        $checked = [];

        foreach ($lines as $index => $quantity) {
            $units = (float) $quantity;
            $amount = (float) ($deducted[$index] ?? 0.0);

            if ($units < 0 || floor($units) !== $units) {
                throw new \InvalidArgumentException('InventoryFixtures: ' . $caller . ' line quantities are whole numbers of units.');
            }

            if ($amount < 0 || $amount > $units) {
                throw new \InvalidArgumentException('InventoryFixtures: ' . $caller . ' deducts between 0 and the line\'s quantity.');
            }

            $checked[] = ['quantity' => (int) $units, 'deducted' => $amount];
        }

        return $checked;
    }

    /**
     * Deduct fixture order lines through the kernel's fulfilment command as a
     * deducting status does: each line's coverage set to its quantity (mode
     * target). The kernel takes the unreserved part from the enabled
     * locations that hold the unit, the default location last. Each line's
     * deductions on its unit are then read back: a line the kernel skipped
     * (an untracked unit, for example, is only logged) would leave a shape
     * other than the one asked for.
     *
     * @param int   $orderId A fixture order.
     * @param array $lines   Entries {item_id, combination_id (int|null), line_id, ordered, quantity};
     *                       a quantity of 0 leaves the line alone.
     *
     * @return void
     *
     * @throws \LogicException When a line's deductions on its unit do not equal its quantity.
     *
     * @since  1.10.0
     */
    private function deductLines(int $orderId, array $lines): void
    {
        $request = [];

        foreach ($lines as $line) {
            if ((float) $line['quantity'] <= 0.0) {
                continue;
            }

            $request[] = [
                'item_id'        => (int) $line['item_id'],
                'combination_id' => $line['combination_id'],
                'quantity'       => (float) $line['quantity'],
                'ordered'        => (float) $line['ordered'],
                'line_id'        => (int) $line['line_id'],
                'mode'           => 'target',
            ];
        }

        if ($request === []) {
            return;
        }

        $this->touched();

        $result = (new InventoryService())->commitReservation(
            request: new CommitmentRequest(sourceType: 'order', sourceId: $orderId, lines: $request),
            context: $this->context(),
        );
        $this->recordOperation(result: $result);

        foreach ($request as $line) {
            $combinationId = (int) $line['combination_id'];
            $net = (float) $this->db->setQuery(
                'SELECT COALESCE(SUM(' . $this->db->quoteName('qty_change') . '), 0) FROM ' . $this->db->quoteName('#__alfa_inventory_movements')
                . ' WHERE ' . $this->db->quoteName('movement_type') . " = 'deduct'"
                . ' AND ' . $this->db->quoteName('source_type') . " = 'order'"
                . ' AND ' . $this->db->quoteName('source_id') . ' = ' . $orderId
                . ' AND ' . $this->db->quoteName('source_line_id') . ' = ' . $line['line_id']
                . ' AND ' . $this->db->quoteName('item_id') . ' = ' . $line['item_id']
                . ' AND ' . $this->db->quoteName('combination_id') . ' = ' . $combinationId,
            )->loadResult();

            if (abs($net + $line['quantity']) > InventoryAvailabilityService::QUANTITY_TOLERANCE) {
                throw new \LogicException(
                    'InventoryFixtures: the kernel deducted ' . (0.0 - $net) . ' of ' . $line['quantity'] . ' on order line #' . $line['line_id']
                    . ' (item #' . $line['item_id'] . ', combination #' . $combinationId . '); the shape was not staged as asked.',
                );
            }
        }
    }

    /**
     * Place fixture order lines through the kernel's placement record, as an
     * order's creation does: each line records whether its stock identity
     * tracks stock at this moment. The records are read back, so a line the
     * kernel did not record never passes for a placed one.
     *
     * @param int[] $lineIds Lines of a fixture order.
     *
     * @return void
     *
     * @throws \LogicException When a line has no placement record afterwards.
     *
     * @since  1.10.0
     */
    private function placeLines(array $lineIds): void
    {
        $this->touched();

        (new InventoryService())->recordPlacement(lineIds: $lineIds, context: $this->context());

        $recorded = array_map('intval', $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('order_item_id') . ' FROM ' . $this->db->quoteName('#__alfa_inventory_line_provenance')
            . ' WHERE ' . $this->db->quoteName('order_item_id') . ' IN (' . $this->inList(ids: $lineIds) . ')',
        )->loadColumn() ?: []);
        $missing = array_values(array_diff(array_map('intval', $lineIds), $recorded));

        if ($missing !== []) {
            throw new \LogicException(
                'InventoryFixtures: the kernel recorded no placement for order line #' . implode(', #', $missing) . '; the order was not placed as asked.',
            );
        }
    }

    /**
     * Scope a fixture tax or discount to its fixture category, then publish
     * it, and only while that scope row exists: the rule is never published
     * without its scope. The state is read back through the affected row.
     *
     * @param string $table      '#__alfa_taxes' or '#__alfa_discounts'.
     * @param int    $ruleId     The rule, written unpublished.
     * @param int    $categoryId Its fixture category.
     *
     * @return void
     *
     * @throws \LogicException When the rule was not published.
     *
     * @since  1.10.0
     */
    private function scopeAndPublish(string $table, int $ruleId, int $categoryId): void
    {
        [$column, $scopes] = self::RULE_SCOPES[$table];

        $this->insertRow(table: $scopes[0], values: [$column => $ruleId, 'category_id' => $categoryId]);

        $this->db->setQuery(
            'UPDATE ' . $this->db->quoteName($table) . ' SET ' . $this->db->quoteName('state') . ' = 1'
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $ruleId
            . ' AND EXISTS (SELECT 1 FROM ' . $this->db->quoteName($scopes[0], 's')
            . ' WHERE ' . $this->db->quoteName('s.' . $column) . ' = ' . $ruleId
            . ' AND ' . $this->db->quoteName('s.category_id') . ' = ' . $categoryId . ')',
        )->execute();

        if ((int) $this->db->getAffectedRows() !== 1) {
            throw new \LogicException('InventoryFixtures: ' . $table . ' #' . $ruleId . ' was not published with its category scope.');
        }
    }

    /**
     * An ordering below every ordering of a rule table, read now: the pricing
     * reads the rules of a product by ordering, then id. (A rule whose
     * ordering is NULL is read before any number; the column defaults to 0.)
     *
     * @param string $table '#__alfa_taxes' or '#__alfa_discounts'.
     *
     * @return int The lowest ordering present minus 1; -1 when no row has one.
     *
     * @since  1.10.0
     */
    private function orderingBelowAll(string $table): int
    {
        $lowest = $this->db->setQuery(
            'SELECT MIN(' . $this->db->quoteName('ordering') . ') FROM ' . $this->db->quoteName($table),
        )->loadResult();

        return ($lowest === null ? 0 : (int) $lowest) - 1;
    }

    /**
     * A name row in every language table of an entity (only the columns that
     * table has; no table or column is created, since DDL would commit an open
     * transaction).
     *
     * @param string      $base  The entity table (#__ prefix).
     * @param int         $id    The entity id.
     * @param string      $name  The name.
     * @param string|null $alias The alias, or null for none.
     * @param array       $extra Further column => value pairs, written where the language table has the column.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function nameRows(string $base, int $id, string $name, ?string $alias, array $extra = []): void
    {
        $key = self::LANGUAGE_TABLES[$base];

        foreach ($this->languageTables(base: $base) as $table) {
            $columns = $this->columnsOf(table: $table);
            $values = [$key => $id];

            if (\in_array('name', $columns, true)) {
                $values['name'] = $name;
            }

            if ($alias !== null && \in_array('alias', $columns, true)) {
                $values['alias'] = $alias;
            }

            foreach ($extra as $column => $value) {
                if (\in_array((string) $column, $columns, true)) {
                    $values[(string) $column] = $value;
                }
            }

            $this->insertRow(table: $table, values: $values);
        }
    }

    /**
     * Delete an entity's rows from every language table it has.
     *
     * @param string $base The entity table (#__ prefix).
     * @param string $ids  Comma list of entity ids.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function removeNameRows(string $base, string $ids): void
    {
        $key = self::LANGUAGE_TABLES[$base];

        foreach ($this->languageTables(base: $base) as $table) {
            $this->remove(
                table: $table,
                sql: 'DELETE FROM ' . $this->db->quoteName($table) . ' WHERE ' . $this->db->quoteName($key) . ' IN (' . $ids . ')',
            );
        }
    }

    /**
     * The existing language tables of an entity that carry its primary column.
     *
     * @param string $base The entity table (#__ prefix).
     *
     * @return string[] Real table names.
     *
     * @since  1.10.0
     */
    private function languageTables(string $base): array
    {
        $key = self::LANGUAGE_TABLES[$base];
        $pattern = '/^' . preg_quote($this->db->replacePrefix($base), '/') . '_[a-z]{2,3}_[a-z]{2,3}$/';
        $tables = [];

        foreach ($this->tables() as $table) {
            if (preg_match($pattern, $table) && \in_array($key, $this->columnsOf(table: $table), true)) {
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /**
     * @return string[] Real table names of the database, read once per teardown or residue.
     *
     * @since  1.10.0
     */
    private function tables(): array
    {
        return $this->tableList ??= array_map('strval', $this->db->getTableList());
    }

    /**
     * @param string $table The table (#__ prefix or real name).
     *
     * @return bool Whether it exists.
     *
     * @since  1.10.0
     */
    private function tableExists(string $table): bool
    {
        return \in_array($this->db->replacePrefix($table), $this->tables(), true);
    }

    /**
     * @param string $table The table (#__ prefix or real name).
     *
     * @return string[] Its column names.
     *
     * @since  1.10.0
     */
    private function columnsOf(string $table): array
    {
        $real = $this->db->replacePrefix($table);

        return $this->columns[$real] ??= array_map('strval', array_keys($this->db->getTableColumns($real)));
    }

    /**
     * @param string $table  The table.
     * @param string $column The column.
     * @param int    $id     The row id.
     *
     * @return string|null The value, or null when the row is missing.
     *
     * @since  1.10.0
     */
    private function readColumn(string $table, string $column, int $id): ?string
    {
        $row = $this->db->setQuery(
            'SELECT ' . $this->db->quoteName($column) . ' AS ' . $this->db->quoteName('value') . ' FROM ' . $this->db->quoteName($table)
            . ' WHERE ' . $this->db->quoteName('id') . ' = ' . $id,
        )->loadObject();

        return $row === null ? null : (string) ($row->value ?? '');
    }

    /**
     * @param string     $column 'id' or 'operation_id'.
     * @param int|string $value  Its value.
     *
     * @return object|null The operation row (operation_id, command, source_type, source_id,
     *                     correlation_id), or null when there is none.
     *
     * @since  1.10.0
     */
    private function operationRow(string $column, int|string $value): ?object
    {
        $select = array_map(
            fn (string $name): string => $this->db->quoteName($name),
            ['operation_id', 'command', 'source_type', 'source_id', 'correlation_id'],
        );

        return $this->db->setQuery(
            'SELECT ' . implode(', ', $select) . ' FROM ' . $this->db->quoteName('#__alfa_inventory_operations')
            . ' WHERE ' . $this->db->quoteName($column) . ' = ' . (\is_int($value) ? (string) $value : $this->db->quote($value)),
        )->loadObject() ?: null;
    }

    /**
     * Orders holding rows the teardown does not remove (ORDER_DEPENDENTS).
     *
     * @param int[] $orderIds Orders.
     *
     * @return array<string, int[]> table => the listed orders holding rows in it; empty when none does.
     *
     * @since  1.10.0
     */
    private function orderDependents(array $orderIds): array
    {
        $orders = $this->inList(ids: $orderIds);

        if ($orders === null) {
            return [];
        }

        $found = [];

        foreach (self::ORDER_DEPENDENTS as $table => [$column, $sourceType]) {
            if (!$this->tableExists(table: $table)) {
                continue;
            }

            $ids = array_map('intval', $this->db->setQuery(
                $this->orderDependentSql(table: $table, column: $column, sourceType: $sourceType, orders: $orders),
            )->loadColumn() ?: []);

            if ($ids !== []) {
                $found[$table] = $ids;
            }
        }

        return $found;
    }

    /**
     * @param string      $table      A table of ORDER_DEPENDENTS.
     * @param string      $column     Its order column.
     * @param string|null $sourceType The source type its rows must carry, or null.
     * @param string      $orders     Comma list of order ids.
     *
     * @return string A SELECT of the listed orders that hold rows in the table.
     *
     * @since  1.10.0
     */
    private function orderDependentSql(string $table, string $column, ?string $sourceType, string $orders): string
    {
        return 'SELECT DISTINCT ' . $this->db->quoteName($column) . ' FROM ' . $this->db->quoteName($table)
            . ' WHERE ' . $this->db->quoteName($column) . ' IN (' . $orders . ')'
            . ($sourceType !== null ? ' AND ' . $this->db->quoteName('source_type') . ' = ' . $this->db->quote($sourceType) : '');
    }

    /**
     * Run one teardown DELETE and count what it removed.
     *
     * @param string $table The table, for the count.
     * @param string $sql   The statement.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function remove(string $table, string $sql): void
    {
        $this->db->setQuery($sql)->execute();
        $count = (int) $this->db->getAffectedRows();

        if ($count > 0) {
            $name = $this->shortName(table: $table);
            $this->removed[$name] = ($this->removed[$name] ?? 0) + $count;
        }
    }

    /**
     * remove() for a table this install may not have.
     *
     * @param string $table The table (#__ prefix).
     * @param string $sql   The statement.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function removeIfTable(string $table, string $sql): void
    {
        if ($this->tableExists(table: $table)) {
            $this->remove(table: $table, sql: $sql);
        }
    }

    // =========================================================================
    //  Small helpers
    // =========================================================================

    /**
     * @return int The next number of this run's markers.
     *
     * @since  1.10.0
     */
    private function next(): int
    {
        return ++$this->sequence;
    }

    /**
     * @param int $n A marker number.
     *
     * @return string 'INVFX-<token>-<n>'.
     *
     * @since  1.10.0
     */
    private function markerFor(int $n): string
    {
        return $this->markerPrefix() . $n;
    }

    /**
     * @return string 'INVFX-<token>-'.
     *
     * @since  1.10.0
     */
    private function markerPrefix(): string
    {
        return self::MARKER . '-' . $this->token . '-';
    }

    /**
     * The start of this run's order references: 'INVFX-', eight hex digits of
     * the token's hash, '-'. The hash of the whole token, not its first
     * letters, so two runs whose tokens share a prefix never mint the same
     * reference (the column is UNIQUE and holds 20 characters).
     *
     * @return string
     *
     * @since  1.10.0
     */
    private function referencePrefix(): string
    {
        return self::MARKER . '-' . substr(md5($this->token), 0, 8) . '-';
    }

    /**
     * @return string 'INVFX-<token>': the claim token of staged obligations and the correlation of
     *                this run's kernel commands.
     *
     * @since  1.10.0
     */
    private function runTag(): string
    {
        return self::MARKER . '-' . $this->token;
    }

    /**
     * @return string The LIKE pattern of this run's markers (the token holds no wildcard).
     *
     * @since  1.10.0
     */
    private function likePrefix(): string
    {
        return $this->markerPrefix() . '%';
    }

    /**
     * @return string The meta data a fixture category carries.
     *
     * @since  1.10.0
     */
    private function categoryMarker(): string
    {
        return (string) json_encode(['invfx' => $this->token]);
    }

    /**
     * The params of this run's item fields: the token its categories carry in
     * their meta data, '{"invfx":"<token>"}'. A field is found by it on a
     * docroot of any release, with or without the field key column.
     *
     * @return string The JSON marker.
     *
     * @since  2.3.0
     */
    private function fieldMarker(): string
    {
        return $this->categoryMarker();
    }

    /**
     * The helper's own unpublished category, made on first use.
     *
     * @return int The category id.
     *
     * @since  1.10.0
     */
    private function defaultCategoryId(): int
    {
        if ($this->defaultCategory === 0) {
            $this->defaultCategory = $this->category(state: 0);
            $this->defaultCategoryInTransaction = $this->inTransaction;
        }

        return $this->defaultCategory;
    }

    /**
     * Forget cached rows that lived only inside a transaction that ended.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function forgetTransactionScoped(): void
    {
        if ($this->defaultCategoryInTransaction) {
            $this->defaultCategory = 0;
            $this->defaultCategoryInTransaction = false;
        }
    }

    /**
     * A write after a completed teardown makes the next teardown run again.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function touched(): void
    {
        $this->torn = false;
    }

    /**
     * @param array|null $result A kernel command's result.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function recordOperation(?array $result): void
    {
        $operationId = (string) ($result['operation_id'] ?? '');

        if ($operationId !== '') {
            $this->operationIds[$operationId] = true;
        }
    }

    /**
     * @return string The current UTC time as SQL.
     *
     * @since  1.10.0
     */
    private function now(): string
    {
        return Factory::getDate('now', 'UTC')->toSql();
    }

    /**
     * @param mixed $value A value for an INSERT.
     *
     * @return string Its SQL literal.
     *
     * @since  1.10.0
     */
    private function literal(mixed $value): string
    {
        return match (true) {
            $value === null  => 'NULL',
            \is_bool($value) => $value ? '1' : '0',
            \is_int($value)  => (string) $value,
            \is_float($value) => $this->number(value: $value),
            default          => $this->db->quote((string) $value),
        };
    }

    /**
     * @param float|null $value A quantity.
     *
     * @return string Its SQL literal.
     *
     * @throws \InvalidArgumentException On INF or NAN.
     *
     * @since  1.10.0
     */
    private function number(?float $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (!is_finite($value)) {
            throw new \InvalidArgumentException('InventoryFixtures: a quantity must be finite.');
        }

        return var_export($value, true);
    }

    /**
     * @param int[] $ids Ids.
     *
     * @return string|null The comma list, or null when there is none (a statement over an
     *                     empty set is skipped, never run as IN (0)).
     *
     * @since  1.10.0
     */
    private function inList(array $ids): ?string
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        return $ids === [] ? null : implode(',', $ids);
    }

    /**
     * @param string[] $values Strings.
     *
     * @return string Their quoted comma list.
     *
     * @since  1.10.0
     */
    private function quotedList(array $values): string
    {
        return implode(',', array_map(fn ($value): string => $this->db->quote((string) $value), $values));
    }

    /**
     * @param string $table A table name (#__ prefix or real).
     *
     * @return string The #__ form, for counts and residue keys.
     *
     * @since  1.10.0
     */
    private function shortName(string $table): string
    {
        $prefix = $this->db->getPrefix();

        return $prefix !== '' && str_starts_with($table, $prefix) ? '#__' . substr($table, \strlen($prefix)) : $table;
    }

    /**
     * @param string $message What to report.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function note(string $message): void
    {
        echo '  NOTE [InventoryFixtures] ', $message, "\n";
    }

    /**
     * Groups holding core.admin, top-most first.
     *
     * @return int[]
     *
     * @since  1.10.0
     */
    private function superUserGroups(): array
    {
        $groups = [];

        foreach ($this->db->setQuery(
            'SELECT ' . $this->db->quoteName('id') . ' FROM ' . $this->db->quoteName('#__usergroups') . ' ORDER BY ' . $this->db->quoteName('lft'),
        )->loadColumn() ?: [] as $groupId) {
            if (Access::checkGroup((int) $groupId, 'core.admin')) {
                $groups[] = (int) $groupId;
            }
        }

        return $groups;
    }

    /**
     * The lowest-id unblocked user in a core.admin group.
     *
     * @return int The user id.
     *
     * @throws \RuntimeException When there is none.
     *
     * @since  1.10.0
     */
    private function superUserId(): int
    {
        $groups = $this->inList(ids: $this->superUserGroups());

        $userId = $groups === null ? 0 : (int) $this->db->setQuery(
            'SELECT ' . $this->db->quoteName('m.user_id') . ' FROM ' . $this->db->quoteName('#__user_usergroup_map', 'm')
            . ' JOIN ' . $this->db->quoteName('#__users', 'u') . ' ON ' . $this->db->quoteName('u.id') . ' = ' . $this->db->quoteName('m.user_id')
            . ' WHERE ' . $this->db->quoteName('u.block') . ' = 0 AND ' . $this->db->quoteName('m.group_id') . ' IN (' . $groups . ')'
            . ' ORDER BY ' . $this->db->quoteName('m.user_id'),
            0,
            1,
        )->loadResult();

        if ($userId <= 0) {
            throw new \RuntimeException('InventoryFixtures: no unblocked Super User to delete adopted items as.');
        }

        return $userId;
    }

    /**
     * The id of the running process, read from the system on every call (a
     * forked worker reads its own).
     *
     * @return int
     *
     * @since  1.10.0
     */
    private static function processId(): int
    {
        return \function_exists('posix_getpid') ? posix_getpid() : (int) getmypid();
    }

    /**
     * The driver's transaction depth (it keeps no public accessor).
     *
     * @return int|null The depth, or null for a driver that does not track one.
     *
     * @since  1.10.0
     */
    private function driverDepth(): ?int
    {
        if (!$this->db instanceof DatabaseDriver) {
            return null;
        }

        $read = \Closure::bind(function (): int {
            return (int) $this->transactionDepth;
        }, $this->db, DatabaseDriver::class);

        return $read();
    }

    /**
     * The fixture transaction was rolled back: what the kernel announced inside it
     * (its AFTER events and success lines, held until the outermost commit) is
     * discarded with it, and never reaches a later arm ({@see PostCommit}).
     *
     * @return void
     *
     * @since  1.14.0
     */
    private function discardAnnounced(): void
    {
        if ($this->db instanceof DatabaseDriver) {
            PostCommit::drop(db: $this->db);
        }
    }

    /**
     * After a full ROLLBACK the connection holds no transaction, but a driver
     * that counts savepoints lowers its depth by one only; set it to zero so
     * the next savepoint-aware caller starts a real transaction.
     *
     * @return void
     *
     * @since  1.10.0
     */
    private function realignDepth(): void
    {
        if (!$this->db instanceof DatabaseDriver) {
            return;
        }

        $reset = \Closure::bind(function (): void {
            $this->transactionDepth = 0;
        }, $this->db, DatabaseDriver::class);

        $reset();
    }
}

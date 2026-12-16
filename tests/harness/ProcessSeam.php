<?php

/**
 * A suite changes no shop row it did not create, not even for a moment.
 *
 * WHY THIS EXISTS. Some arms need the shop configured otherwise than it is: a
 * payment plugin switched off, a permission granted to a group, a component
 * setting or a carrier's settings changed, a group placed in the tree, every
 * shop tax unpublished. Written into the shop's own rows and put back
 * afterwards, every such change is live for every visitor while the suite runs,
 * and a run stopped in between leaves it there: groups nobody created by hand,
 * grants to groups that no longer exist, a gateway switched off. And storing a
 * Joomla group rebuilds the nested set of the whole group tree, so even a group
 * removed again leaves the shop's own groups renumbered.
 *
 * WHAT IT DOES. It gives the shop's table a stand-in in THIS PROCESS'S database
 * connection and nowhere else: a temporary copy under the table's own name,
 * which the server shows to this connection in place of the real table. Every
 * query of this process, the product's own included, reads and writes the
 * copy; every other process, the shop's visitors included, reads the real
 * table. The server drops the copy when the connection closes, so a run that
 * is killed leaves nothing of it. The product's own queries are what read the
 * changed configuration, so an arm still proves the product reads it.
 *
 *   - It is engaged outside a transaction only, so the statements that make a
 *     copy can never commit a transaction the suite has open.
 *   - Every row made in a copy takes an id from a range of this run's own, far
 *     above any real id, so no statement keyed by such an id can ever reach a
 *     real row.
 *   - A column a suite needs is added to the copy, never to the shop's table:
 *     the name must answer with this connection's copy, or nothing is altered.
 *   - Its writes join the seam's own temporary marker table, so they cannot run
 *     on a connection that does not hold the copies. A connection the driver
 *     opens anew (Joomla reconnects on its own after a lost connection and runs
 *     the statement again; a suite that forks disconnects on purpose) is given
 *     the copies again, with every write replayed, before any statement runs on
 *     it: the driver announces each connection it opens, and the seam answers
 *     that announcement. A driver that announces nothing is left unable to
 *     connect anew, so the run fails rather than reach a real table.
 *   - Caching is off in this process, and the cache its code keeps on its own
 *     (the product's stored trees and throttles, which ask for caching
 *     whatever the site's setting) is kept in a folder of this process's own,
 *     in files, never in the site's cache folder or cache store: no answer read
 *     from a copy is stored where another process, a visitor's included, would
 *     read it. The folder goes when the process ends (cacheFolder()). A run of
 *     its own tables (IsolatedRun) keeps its cache the same way (ownCache()).
 *   - Its log lines are written in a folder of the seam's own (logFolder()),
 *     never in the site's log folder: a line the run's work writes, deferred
 *     ones among them, names rows of the copies, which are no record of the
 *     shop's. Every process that adopts the copies writes there too, so a suite
 *     reads its requests' lines beside its own; the folder goes when the
 *     process that made it ends. On a run of its own tables the run's log
 *     folder is that folder.
 *   - A method made in a copy after this process first read the published
 *     methods is never offered in it: AlfaHelper::loadedMethods() reads them
 *     once per request (payment and shipping alike), and a command-line run is
 *     one request. A placement that names such a shipping method is refused
 *     ("Invalid shipping method"). Make every method a placement will choose
 *     before the first cart is priced or placed; the parcel ledger reads a
 *     method by its id and sees a later one (checkout/shipping-vat-suite.php
 *     [H37], [H38]).
 *   - A write through the seam is a write, nothing more: what the process
 *     remembers of the table (Access, PluginHelper, ...) is dropped by the suite
 *     exactly as it was after its own UPDATE. A child, which booted before it
 *     held the copies, drops it all once it has adopted them.
 *   - When it makes a copy it keeps the real table's rows as they are, each
 *     row's key and a checksum of each column, in the database (RowSums: no row
 *     passes through PHP, so the run's memory does not grow with the shop's
 *     rows); untouched() compares them in SQL with the real rows, judges every
 *     row that is missing or changed, and names any real row that carries an id
 *     of this run's range. A process that adopts the copies keeps none: its
 *     parent judges the real rows. The run never writes a real table it holds a copy of, but
 *     the shop (its runner, its crons, its visitors), the people working on it
 *     and a process of the run that did not adopt the copies do. A table the
 *     shop writes on its own (BackgroundTables: its queue, its bells, its
 *     index) and a table the seam holds empty (the runner's, above) are judged
 *     by this run's id range alone. In any other, a change is counted only
 *     when it is the run's (attribution(), the one rule of it): the row names
 *     an id of this run's range, in any column, as a number or inside a text;
 *     or it names a record the run made (a task by the record it is about)
 *     or a user the run acted as or made (ShopChanges::namesRun()), which is
 *     how a process of the run that did not adopt the copies writes a row. A
 *     change of a shop product's stock (STOCK: a product's or a variant's
 *     stock columns, a stock record, a reservation) is counted whoever made
 *     it, saying who is named on it (stock()): tests never consume the shop's
 *     stock. Every other change is printed as an ENV line naming the table,
 *     the row and the columns that changed, and with the person named on it
 *     when one is, and is not counted (the runner shows every ENV line under
 *     its suite): a change by the shop's own work, which names no one, a
 *     person's change, a row only renumbered in its tree (lft and rgt, which
 *     Joomla renumbers in a whole nested set when a row is added or removed
 *     anywhere in it), and a row gone, which names no one once it is gone.
 *     That a row gone is another writer's rests on the proof below that every
 *     process of the run held the copies; when one did not, every change and
 *     every row gone in these tables is counted as possibly its. Every row of
 *     this run's range in the shop is counted.
 *
 * The runner's tables are always held with the first copy, whatever the
 * suite names. Its queue (alfa_tasks), the work it owes beside the queue (the
 * stock obligations, alfa_inventory_effect_outbox, and the deliveries to the
 * shop's receivers, alfa_outbound_deliveries), the receivers themselves with
 * their secrets (alfa_outbound_consumers) and the bells its jobs and checks
 * raise (alfa_notifications) start empty. A change the run's work records
 * finds no receiver of the shop's, so the delivery job, run in a process of
 * the run, never reaches one, nor signs with its secret; a suite that needs a
 * receiver makes one of its own in its copy. A job, an obligation or a
 * delivery the run writes (an order's e-mail or stock single, the stock an
 * order's change owes, the word a receiver is owed of it, a delayed run of the
 * shop's checks) names rows that exist only in this process's copies, and the
 * shop's runner, a cron or a visitor would take it from the real tables (its
 * owe() reads the obligations and the deliveries owed there) and apply it to,
 * or send it about, rows that are not the shop's: a delivery would reach the
 * shop's real receivers.
 * The other way round, a tick in the run's processes would take a job of the
 * shop's from a copy that held it, run it against the run's copies and mark it
 * done only there, so the shop would run it again; and a bell the run's work
 * raises, updates or withdraws (the staff notice of failed work, which counts
 * the run's queue) would be the shop's bell rewritten with the run's figures.
 * Its slots and gates (alfa_task_slots) and the rows it keeps of its own
 * (alfa_meta: its last tick, a pause, its web-cron key, the stamps and stored
 * results of its checks) are held whole, and the gates in the copy are shut: no
 * request of the run opens one, so none ticks the runner beside its answer, a
 * tick that would heal the shop's own work from the real tables. A suite runs
 * its own work itself, by its batch or by its job. In the copies only this
 * process sees what the run queues, owes, raises and keeps, and never the
 * shop's queue, obligations, deliveries or bells; they go with the
 * connection, so a suite neither removes nor withdraws them, and its "nothing
 * of the run is left" reads the real tables on a connection of its own, where
 * none may be. A process the suite starts
 * holds the runner's tables of its own the same way (adopt()): what it writes
 * there its parent never reads, so it says it in its answer (runnerWrites()),
 * and a suite whose next process must begin from it holds it with carry().
 * What Joomla's own plugins write on a record's save, change of state or
 * delete is held with the first copy too: its action log and its custom
 * fields' values empty (EVENTS_EMPTY), the custom fields they are read by
 * whole (EVENTS_WHOLE); what a request of the run writes there is the run's.
 * Joomla's extensions are held with the first copy too, whole but for the
 * settings of the payment and shipping plugins, which the copy takes blank
 * (BLANKED, the one list of it, which IsolatedRun's tables take blank too):
 * they may hold the keys of the shop's gateways, and an event the run's work
 * defers (a payment's, a shipment's) then never reaches a gateway with live
 * settings. The real rows keep their settings.
 * Joomla's registries filled on the first use of a feature
 * (BackgroundTables::FIRST_USE, the one list of them: Smart Search's content
 * types) are held with the first copy too, whole: a sealed save fires the
 * content event, Smart Search loads its finder plugins and each registers its
 * content type where none is; on a site where nothing did before, that
 * registration is written in the copy, never refused by the seal and never in
 * the shop's table.
 * The runner's tables are the tables read back by default: a suite names any
 * other table it holds whose rows its processes write and it reads
 * (readBack(): the webhooks a REST request makes, changes or deletes), and
 * what they write there is answered and carried the same way.
 *
 * What the product derives from the tables a process holds is held with them
 * (DERIVATIONS, the one map of it). A derivation reads some tables and writes
 * others from what it read; over a copy that differs from the shop's table it
 * would write the shop's real rows from the run's figures, and remove real
 * rows the copy no longer accounts for. The alignment of the price contexts is
 * one: every save of a product, a price, a discount or a tax runs it, it reads
 * the group sets the customers hold, and it drops every set and context it no
 * longer reads as held, with their index rows, so a copy that took a
 * membership away would drop the shop's own. A process that holds a copy of a
 * table a derivation reads holds every table that derivation writes too,
 * whole, so it sees the shop's rows there as the shop does and only the run's
 * own changes move, in the copies (copies()). A process the suite starts
 * holds them the same way, copied from the shop's tables when it starts: what
 * its parent derived there before is not handed down.
 *
 * The shop's foreign keys hold in the copies too. A temporary table has none:
 * CREATE TEMPORARY TABLE ... LIKE leaves them out, and the server keeps none on
 * a temporary table. The product relies on them: a rewrite of a product's
 * index rows deletes the rows and leaves the rules beside them to ON DELETE
 * CASCADE (fk_price_index_discounts_row). Over copies without it the old rules
 * stayed, the rules written again broke on their key, and the rewrite was left
 * to the catalogue job without a word (build 79, tax-scope TX6). When it
 * copies a table, the seam reads the shop's foreign keys of it. It carries ON
 * DELETE CASCADE, the one rule the shop's schema uses, and refuses to copy a
 * table whose key has another; ON UPDATE is not carried, as the product never
 * changes a key a row refers to. It watches this process's statements (the
 * driver's query monitor, which hands each statement on to the monitor that
 * was attached before it). After a statement that removes rows from a table
 * such a copy refers to, and before the next statement runs, it deletes the
 * copy's rows that no longer find the row they refer to, and on down, as the
 * server would. A suite runs an operation under a monitor of its own with
 * monitored(), which hands back the monitor it found, the seam's watch, however
 * the operation ends; a suite never sets a monitor itself (build 80: two suites
 * set theirs by hand and put none back). The statements run meanwhile were not
 * watched, so the seam then sweeps every copy that refers to another table: it
 * counts the driver's statements. untouched() fails when the watch was not
 * handed back.
 *
 * A process the suite starts gets the same copies: every write is also kept in
 * the environment variable ALFA_TEST_SEAM, which a child inherits, and the
 * child replays it with adopt(). The seam is never read from the database.
 *
 * Every process of the run holds the copies, and it is proven, not assumed: a
 * process of the run that wrote a real table it should have held a copy of
 * would leave a change or a gone row that names nothing of the run. A process
 * the suite starts states in its answer what it holds (adoption(): the run's
 * range and every table), and the suite checks it with adopted(), which fails
 * naming the process and the tables it does not hold: a REST request's answer
 * (ApiCall), a worker's ready line (SuiteWorker), a page process's answer. A
 * process that is no Joomla process (a plain connection that holds a lock or
 * writes as another writer would, a receiver of the shop's deliveries) cannot
 * hold the copies: plain() refuses it when its code or the statements it is
 * handed name a table the run holds. A fork keeps this process's driver, and
 * the connection it opens is given the copies before its first statement
 * (above). A process refused either way is counted by untouched().
 *
 * The product opens a connection of its own in one place: SchemaChange, which
 * changes the columns and the keys of the customers' details for a checkout
 * field, so that the change can stand apart from the transaction around it. A
 * copy cannot be reached from that connection, so engage() refuses to hold a
 * table the product writes there (OWN_CONNECTIONS);
 * tests/setup/process-seam-suite.php [PS10] reads the product's code and fails
 * when another place opens a connection of its own. An arm that changes such
 * a table runs on a run of its own tables (harness IsolatedRun), where that
 * connection takes the run's prefix from the configuration the run sets.
 * With ALFA_SEAM_TRACE=1 in the environment each write also prints one line to
 * STDERR, so a probe that stops the run from outside knows a change is in force.
 *
 * THE SEAL. A suite whose work needs no row of the shop's, not even its own rows
 * for a moment, holds every table its work writes and seals the process around
 * that work: seal(), then unseal() once it is done, before its teardown and the
 * removal of the run's own Super User, which write the shop's tables. While
 * sealed, every statement of this process is read before it runs (the seam's
 * watch, and a suite's monitor under monitored()): one that would write a table
 * the process holds no copy of, or lock rows of one, is refused before it
 * reaches the server, so the shop's table is neither written nor locked, not
 * even inside a transaction that is rolled back. What it reaches is read off
 * the statement (reaches()), a name inside a string aside: every table a
 * statement that writes names, the one it writes and every one it reads, which
 * it reads under locks (an INSERT ... SELECT, a subquery of an UPDATE or a
 * DELETE: shared next-key locks to the end of the transaction at REPEATABLE
 * READ), every table a statement that changes or locks one names, and a
 * locking read's; the seam's own read of a table it is copying goes through
 * (copy()); a temporary table the process makes is its own. A real table
 * another connection must see (a column the product changes on a connection
 * of its own, a lock another connection holds) is a table of a run's own,
 * under the run's prefix (harness IsolatedRun): never one made among the
 * shop's. The refusal is thrown, and untouched() counts it even when the code that ran it
 * caught it, naming the tables, so a table the suite forgot to hold is named
 * the first time its work reaches it. The process's session row (Joomla
 * records one in #__session the first time work asks for the session) is in
 * the default seal's copy of #__session, the process's own, sealed or not
 * (harness DefaultSeal).
 *
 * WHO CALLS IT. A suite, once its container exists and before its first
 * fixture, names the tables it needs to change:
 *
 *   require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
 *   ProcessSeam::engage($db, 'assets', 'usergroups');
 *
 * then writes through it, never with its own statement: update(), insert(),
 * link(), delete(), column(), group() and carry(), runs an operation under a
 * monitor of its own with monitored(), seals the work that must reach no table
 * of the shop's with seal() and unseal(), and names with readBack()
 * the tables beside the runner's whose rows its processes write and it reads.
 * It asserts ProcessSeam::untouched() is
 * empty; shopSchema() reads the shop's own definition of a table; copies()
 * says which tables engage() holds for the tables named. A child
 * bootstrap calls ProcessSeam::adopt($db) right after its container exists.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

require_once __DIR__ . '/BackgroundTables.php';
require_once __DIR__ . '/Components.php';
require_once __DIR__ . '/DefaultSeal.php';
require_once __DIR__ . '/ProcessEnd.php';
require_once __DIR__ . '/OwnFolders.php';
require_once __DIR__ . '/RowSums.php';
require_once __DIR__ . '/ShopChanges.php';

use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\UserGroupsHelper;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Table\Usergroup;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseEvents;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Event\ConnectionEvent;
use Joomla\Database\QueryMonitorInterface;

final class ProcessSeam
{
    /** The environment variable a child reads the seam from. */
    public const ENV = 'ALFA_TEST_SEAM';

    /** The word the copies' folders are named by (ownFolders()). */
    public const FOLDERS = 'zseam';

    /**
     * Seconds after which the copies' folders an earlier process left are removed by the next one: no process of a
     * suite outlives the runner's limit and the time it is given to end (SuiteRun::TIMEOUT and GRACE, 16 minutes), so
     * an hour leaves a suite run by hand its own (build 88: build 87's folders, under two hours old when the last seam
     * process of the night started, stayed).
     */
    public const FOLDERS_KEPT = 3600;

    /** The runner's tables held with the first copy and empty: its queue, the work it owes beside it, the receivers that work goes to, its bells (see the header). */
    public const RUNNER_EMPTY = ['alfa_tasks', 'alfa_inventory_effect_outbox', 'alfa_outbound_deliveries', 'alfa_outbound_consumers', 'alfa_notifications'];

    /** The runner's tables held with the first copy and whole: its slots and gates, the gates shut, and its own rows. */
    public const RUNNER_WHOLE = ['alfa_task_slots', 'alfa_meta'];

    /**
     * What Joomla's own plugins write when a record of the component is saved, changes state or is deleted, held with
     * the first copy and empty, as the runner's queue is: the action log (actionlog/joomla: an administrator's change, a
     * REST request's delete or sign-in) and the custom fields' values (system/fields: a save writes them, a delete
     * removes the record's). What a request of the run writes there is the run's, in its copies, neither refused nor
     * in the shop's (builds 92 and 94, PS6: the default seal refused the log line, then the values' removal, and the
     * REST delete answered 409, then 500). The shop's rows are never read. process-seam PS26 reads Joomla's plugins.
     */
    public const EVENTS_EMPTY = ['action_logs', 'fields_values'];

    /**
     * What those plugins read under a write's locks, held with the first copy and whole: the custom fields, by which
     * system/fields removes a deleted record's values (DELETE ... WHERE field_id IN (SELECT id FROM fields ...)).
     */
    public const EVENTS_WHOLE = ['fields'];

    /**
     * What a copy of a table takes blank, by table and column, held with the first copy (the header): the rows it applies
     * to (a condition on the shop's row) and the value they take. The settings of the payment and shipping plugins may
     * hold the keys of the shop's gateways, and a run needs those plugins enabled only; every other extension, the
     * component among them, keeps its settings, which the product reads. IsolatedRun's tables take them blank too.
     *
     * @var array<string, array<string, array{0: string, 1: string}>>
     */
    public const BLANKED = [
        'extensions' => ['params' => ["`type` = 'plugin' AND `folder` IN ('alfa-payments', 'alfa-shipments')", '{}']],
    ];

    /**
     * What the product's delete of a record writes beside the record's own tables, by the table the record is in: a
     * process that holds that table holds these too, whole (copies()), so the delete runs in its copies (build 95, PS6:
     * a currency's delete over REST repointed the carts off it, a table the request held no copy of, and the default
     * seal refused it). A product's are its variants' too, whose delete takes the same carts' lines and requests.
     * process-seam PS27 reads the delete's code. Each with where the product writes it.
     *
     * @var array<string, array<string, string>>
     */
    public const DELETES = [
        'alfa_currencies' => ['alfa_cart' => 'CurrencyModel::repointCartsToDefaultCurrency(), CartRepository::repointCurrency(): the carts moved off a deleted currency onto the default one'],
        'alfa_items' => [
            'alfa_cart' => 'ItemModel::delete(), CartRepository::removeLinesForItems(): the carts whose lines went, touched',
            'alfa_cart_items' => 'ItemModel::delete(), CartRepository::removeLinesForItems(): the carts\' lines of a deleted product',
            'alfa_cart_item_fields' => 'ItemModel::delete(), CartRepository::removeLinesForItems(): those lines\' fields',
            'alfa_stock_alerts' => 'ItemModel::delete() (StockAlerts::TABLE), and the delete of its variants, StockAlerts::forgetCombinations(): the back-in-stock requests for them',
        ],
    ];

    /**
     * What the product derives from tables a process may hold (the header): per derivation, the tables it reads and
     * the tables it writes from what it read. A process holding a copy of a table a derivation reads holds every table
     * it writes too, whole (copies()). tests/setup/process-seam-suite.php reads the derivation's code and fails when
     * it names a table this map does not, or the map one it does not name.
     *
     * The price contexts: PriceIndexSyncService::alignContexts(), which every save of a product, a price, a discount or
     * a tax runs before it writes the index rows of what it saved. It reads the group sets the customers hold (their
     * users, memberships and groups, and the users component's options, which name the guests' group and the new
     * users' group) and the groups, places, currencies and customers the prices, discounts and taxes name (with
     * PriceContext's lineage of a group and PlaceTree); it records each set and context new to what it read, and drops
     * each one it no longer reads as held, with its index rows; the save then writes its products' index rows and the
     * rules beside them for every context. Its own facts are the runner's rows (alfa_meta), held by every process. On
     * a shop with no prepared context it marks every published product (alfa_items) for the catalogue job, which
     * rebuilds them from the shop's own tables.
     *
     * @var array<string, array{reads: list<string>, writes: list<string>}>
     */
    public const DERIVATIONS = [
        'price contexts' => [
            'reads' => [
                'users', 'user_usergroup_map', 'usergroups', 'alfa_items_prices', 'alfa_discounts', 'alfa_discount_users',
                'alfa_discount_usergroups', 'alfa_discount_places', 'alfa_taxes', 'alfa_tax_users', 'alfa_tax_usergroups',
                'alfa_tax_places', 'alfa_places', 'extensions',
            ],
            'writes' => ['alfa_price_group_sets', 'alfa_price_contexts', 'alfa_items_price_index', 'alfa_items_price_index_discounts'],
        ],
    ];

    /**
     * The tables the product writes on a connection of its own, which no copy reaches (the header), and what writes
     * them there: engage() refuses to hold them.
     *
     * @var array<string, string>
     */
    public const OWN_CONNECTIONS = [
        'alfa_user_info' => 'SchemaChange, the columns and the keys of a checkout field',
    ];

    /** The runner's slots, among them its gates. */
    private const SLOTS = 'alfa_task_slots';

    /** The first id of the first range, far above any a shop numbers, and how many ids one holds (range()). */
    private const RANGES = 1_900_000_000;
    private const RANGE = 10_000;

    /** How many ids of a run's range are kept for groups; rows a copy numbers itself start above them. */
    private const GROUP_IDS = 5000;

    /** @var DatabaseDriver|null The driver whose connection holds the copies. */
    private static ?DatabaseDriver $db = null;

    /** @var mixed The connection that holds them, as the driver's getConnection() gives it. */
    private static mixed $connection = null;

    /** @var DatabaseDriver|null A connection of the seam's own, on the real tables. */
    private static ?DatabaseDriver $real = null;

    /** @var array<string, true> The tables this process holds a copy of (without the prefix). */
    private static array $tables = [];

    /** @var int The first id of this run's range. */
    private static int $base = 0;

    /** @var int Groups made so far. */
    private static int $groups = 0;

    /** @var array[] Every write, in order, as a child replays it. */
    private static array $writes = [];

    /** @var array<string, array{0: list<string>, 1: RowSums|null}> Per table copied: its key columns and its real rows as they were when the copy was made (none for a table judged by the run's id range alone). */
    private static array $snapshots = [];

    /** @var bool Whether this process adopted its parent's copies (adopt()): it keeps no real rows, its parent judges them. */
    private static bool $adopted = false;

    /** @var array{0: string, 1: int}|null The window untouched() judges a change in: opened with the first copy (ShopChanges::window()). */
    private static ?array $window = null;

    /** @var array<string, true> The tables held beside the runner's whose writes a process answers (readBack()). */
    private static array $readBack = [];

    /** @var array<string, array<string, string>> Per table read back, each row's digest once the copies were complete. */
    private static array $readStart = [];

    /** @var array<string, list<string>> Per copy, the columns its table computes itself (GENERATED), never written. */
    private static array $generated = [];

    /** @var array<string, string> Per table copied that numbers its rows itself: its AUTO_INCREMENT column (id, extension_id). */
    private static array $serials = [];

    /** @var bool Whether the copies are being made again on a new connection. */
    private static bool $restoring = false;

    /** @var string The folder this process's cache is kept in, made when the seam is engaged: '' until then. */
    private static string $cacheFolder = '';

    /** @var string The folder the log lines of the run's processes are written in, the seam's own: '' until it is engaged. */
    private static string $logFolder = '';

    /**
     * @var array<string, list<array{0: string, 1: list<string>, 2: list<string>}>> Per copy (without the prefix) whose
     *      table refers to another: the shop's foreign keys, each as the table referred to (with the prefix), the
     *      copy's columns and that table's columns, in order.
     */
    private static array $foreignKeys = [];

    /** @var array<string, true> The tables (with the prefix) rows were removed from since the copies referring to them were swept. */
    private static array $removedFrom = [];

    /** @var QueryMonitorInterface|null The seam's watch over this process's statements (the header). */
    private static ?QueryMonitorInterface $watcher = null;

    /** @var int The driver's count of statements when the watch last saw one. */
    private static int $watched = 0;

    /** @var list<string> Each process of the run that did not hold the copies (adopted(), plain()), and why. */
    private static array $strays = [];

    /** @var bool Whether this process writes only what it holds (seal()), until unseal(). */
    private static bool $sealed = false;

    /** True while copy() reads a shop table into the stage of its copy: the one statement the seal lets through (copy()). */
    private static bool $copying = false;

    /** Whether the extensions' classes were made reachable in this process (extensionClasses()). */
    private static bool $mapped = false;

    /** @var array<string, true> The temporary tables this process made, by name with the prefix, as the watch saw them. */
    private static array $temporary = [];


    /** @var list<string> Each statement the seal refused, as untouched() names it. */
    private static array $refused = [];

    /**
     * Give these tables a copy in this process's connection.
     *
     * @param DatabaseInterface $db     The process's driver.
     * @param string            ...$tables Table names without the prefix ('assets', 'alfa_shipments').
     *
     * @return void
     *
     * @since  1.14.0
     */
    public static function engage(DatabaseInterface $db, string ...$tables): void
    {
        // The default seal's record, watching the site's driver from here at the latest (harness DefaultSeal).
        DefaultSeal::begin();
        // The component's classes the copies name (the runner's gates), before the suite's application loads them.
        self::extensionClasses();

        if (!$db instanceof DatabaseDriver) {
            throw new \LogicException('the seam needs a database driver');
        }

        if (self::$db !== null && self::$db !== $db) {
            throw new \LogicException('the seam holds one driver per process');
        }

        $unreached = array_intersect_key(self::OWN_CONNECTIONS, array_flip(self::copies($tables)));

        if ($unreached !== []) {
            throw new \LogicException('the seam cannot hold ' . implode(', ', array_keys($unreached)) . ': the product writes it on a connection of its own ('
                . implode('; ', $unreached) . '), which no copy reaches');
        }

        $db->connect();

        if (self::$db === null) {
            if ((int) $db->setQuery('SELECT @@in_transaction')->loadResult() !== 0) {
                throw new \LogicException('the seam is engaged outside a transaction only');
            }

            $base = self::$base ?: self::range();
            $marker = $db->quoteName('#__alfa_process_seam');
            $db->setQuery('CREATE TEMPORARY TABLE ' . $marker . ' (run INT NOT NULL)')->execute();
            $db->setQuery('INSERT INTO ' . $marker . ' (run) VALUES (' . $base . ')')->execute();

            self::$db = $db;
            self::$connection = $db->getConnection();
            self::$base = $base;
            self::watch($db);

            self::ownCache();
            self::ownLog();

            // A connection the driver opens anew holds no copy: it is given them again before any
            // statement runs on it. Without the driver's announcement it cannot connect anew at all.
            try {
                $db->getDispatcher()->addListener(DatabaseEvents::POST_CONNECT, [self::class, 'reconnected']);
            } catch (\UnexpectedValueException) {
                $options = new \ReflectionProperty(DatabaseDriver::class, 'options');
                $held = $options->getValue($db);
                $held['host'] = 'localhost';
                $held['port'] = null;
                $held['socket'] = '/nonexistent/alfa-process-seam-holds-this-connection.sock';
                $options->setValue($db, $held);
            }
        }

        self::assertConnection();
        $first = !isset(self::$tables[self::RUNNER_EMPTY[0]]);

        foreach (self::copies($tables) as $table) {
            if (isset(self::$tables[$table])) {
                continue;
            }

            self::refuseInTransaction();
            // Held once its copy is whole (copy()).
            self::copy($table);
            self::$writes[] = ['engage', $table];
        }

        // The folders are the process's that made the copies first: a process that adopts them (adopt()) is handed
        // their names in its parent's writes, which it replays, and makes none of its own (build 88 and 89: a worker
        // that adopted the copies made a pair of its own and, killed mid-work as its suite ends it, left them).
        if ($first) {
            self::markReadStart();

            if (!self::$adopted) {
                self::ownFolders();
            }
        }

        self::release();
        self::export();
    }

    /**
     * The copies' upload folder and download store (harness OwnFolders), as a run has its own: made under the site's
     * tmp at the first engage of the process that makes the copies, unless it has its folders already, and named in the
     * component's settings of the copy of Joomla's extensions, through the seam's own write, so a process that adopts
     * the copies takes them too, and makes none of its own (engage()).
     * The media code and the store of purchased files then write and delete there, never in the shop's folders.
     * Removed at this process's end, however it ends but by SIGKILL; a leftover of a process the word left, older than
     * the tables of kept rows are kept (RowSums::KEPT), is removed by the next one (several sealed processes may run at
     * once).
     *
     * @throws \RuntimeException When a folder cannot be made, or the copy holds no row of the component.
     *
     * @since  3.0.0
     */
    private static function ownFolders(): void
    {
        if (OwnFolders::upload() === null) {
            OwnFolders::make(word: self::FOLDERS, prefix: self::FOLDERS . bin2hex(random_bytes(3)) . '_', olderThan: self::FOLDERS_KEPT);
        }

        $db = self::$db;
        $component = $db->setQuery(
            'SELECT params FROM ' . $db->quoteName('#__extensions') . " WHERE type = 'component' AND element = 'com_alfa'",
        )->loadResult();

        if ($component === null) {
            throw new \RuntimeException('the copy of the extensions holds no row of the component: the copies\' folders cannot be named');
        }

        $settings = json_decode((string) $component, true);
        self::update('extensions', ['params' => (string) json_encode(OwnFolders::settings(settings: \is_array($settings) ? $settings : []))], ['type' => 'component', 'element' => 'com_alfa']);
        // Joomla's components read again, from the copy.
        self::refresh('extensions');
    }

    /**
     * What a copy of a table takes from the shop's, column by column: each column as it is, a column BLANKED names its
     * blank value in the rows it applies to.
     *
     * @param string       $table   The table, without the prefix.
     * @param list<string> $columns Its columns, without quotes.
     *
     * @return string The list a SELECT of the shop's table says.
     *
     * @since  3.0.0
     */
    public static function selected(string $table, array $columns): string
    {
        return implode(', ', array_map(
            static fn (string $column): string => isset(self::BLANKED[$table][$column])
                ? 'CASE WHEN ' . self::BLANKED[$table][$column][0] . " THEN '" . str_replace("'", "''", self::BLANKED[$table][$column][1]) . "' ELSE `" . $column . '` END'
                : '`' . $column . '`',
            $columns,
        ));
    }

    /**
     * The tables engage() holds for the tables a suite names: the runner's, Joomla's extensions (their payment and
     * shipping plugins' settings blank: BLANKED), Joomla's first-use registries (BackgroundTables::FIRST_USE), the ones
     * named, and every table a derivation writes from one of them (DERIVATIONS), until nothing more is added.
     *
     * @param list<string> $tables Table names without the prefix, or with #__.
     *
     * @return list<string> Without the prefix, each once.
     *
     * @since  3.0.0
     */
    public static function copies(array $tables): array
    {
        $all = array_values(array_unique(array_map(self::name(...), [
            ...self::RUNNER_EMPTY, ...self::RUNNER_WHOLE, ...self::EVENTS_EMPTY, ...self::EVENTS_WHOLE, ...array_keys(self::BLANKED), ...array_keys(BackgroundTables::FIRST_USE), ...$tables,
        ])));

        do {
            $held = \count($all);

            foreach (self::DELETES as $table => $written) {
                if (\in_array($table, $all, true)) {
                    $all = array_values(array_unique([...$all, ...array_keys($written)]));
                }
            }

            foreach (self::DERIVATIONS as $derivation) {
                if (array_intersect($derivation['reads'], $all) !== []) {
                    $all = array_values(array_unique([...$all, ...$derivation['writes']]));
                }
            }
        } while (\count($all) > $held);

        return $all;
    }

    /**
     * The folder this process's cache is kept in while the seam is engaged (the header): '' before.
     *
     * @return string The folder's path.
     *
     * @since  3.0.0
     */
    public static function cacheFolder(): string
    {
        return self::$cacheFolder;
    }

    /**
     * The extensions' classes reachable, the component's among them, as Joomla's application makes them
     * (ExtensionNamespaceMapper: the namespaces of the extensions the site has installed): once per process. A run or a
     * seam starts before the suite's application, where nothing has made them reachable yet, and its own work names the
     * component's classes (the runner's gates, shutGates()): build 87 stopped 46 suites there, the class not found. The
     * one place the harness does it: IsolatedRun::start() on a site, engage() and adopt().
     *
     * @since  3.0.0
     */
    public static function extensionClasses(): void
    {
        if (self::$mapped) {
            return;
        }

        self::$mapped = true;
        \JLoader::register('JNamespacePsr4Map', JPATH_LIBRARIES . '/namespacemap.php');
        (new \JNamespacePsr4Map())->load();
    }

    /**
     * Shut the runner's gates in a table of its slots of the run's own (a copy, or a run's table): no request of the run
     * opens one, so none ticks the runner after its answer, which would run the run's work, deliveries to receivers
     * among them, beside the suite's arms. The one statement of it, for the seam's copies and for IsolatedRun's tables.
     *
     * @param DatabaseInterface $db    The connection the table is written on.
     * @param string            $table The table, '#__' first or its full name.
     *
     * @since  3.0.0
     */
    public static function shutGates(DatabaseInterface $db, string $table): void
    {
        $db->setQuery(
            'UPDATE ' . $db->quoteName($table) . " SET lease_until = '9999-12-31 23:59:59.999' WHERE name IN ("
            . implode(', ', array_map([$db, 'quote'], [Runner::GATE_PAGE, Runner::GATE_ENDPOINT, Runner::GATE_API])) . ')',
        )->execute();
    }

    /**
     * The folder the log lines of the run's processes are written in (the header): '' before the seam is engaged.
     *
     * @return string The folder's path.
     *
     * @since  3.0.0
     */
    public static function logFolder(): string
    {
        return self::$logFolder;
    }

    /**
     * Caching off for this process, and the cache its code keeps on its own in a folder of this process's own, in
     * files: Joomla's cache takes its folder and its store from the application's configuration (cache_path,
     * cache_handler) each time a cache is made, so every cache made after this is kept there, a store the site names
     * (a server's memory store) included; the one the product keeps for the process (CategoryHelper's) is made again.
     * The folder is removed when the process ends, after every other shutdown function, and only by the process that
     * made it. Once a process: the seam's first copy calls it, and so does a run of its own tables (IsolatedRun).
     *
     * @throws \RuntimeException When the folder cannot be made.
     *
     * @since  3.0.0
     */
    public static function ownCache(): void
    {
        if (self::$cacheFolder !== '') {
            return;
        }

        $folder = sys_get_temp_dir() . '/alfa-process-seam-cache-' . getmypid() . '-' . bin2hex(random_bytes(4));

        if (!is_dir($folder) && !mkdir($folder, 0700, true) && !is_dir($folder)) {
            throw new \RuntimeException('the seam cannot make this process\'s cache folder ' . $folder);
        }

        self::$cacheFolder = $folder;
        $settings = ['caching' => 0, 'cache_handler' => 'file', 'cache_path' => $folder];

        foreach ($settings as $name => $value) {
            Factory::getContainer()->get('config')->set($name, $value);
            Factory::$application?->set($name, $value);
        }

        // The one cache the product keeps made for the process (the categories' trees) is made again, here, when it was
        // made before this.
        $kept = 'Alfa\\Component\\Alfa\\Site\\Helper\\CategoryHelper';

        if (class_exists($kept, false)) {
            (new \ReflectionProperty($kept, 'cacheController'))->setValue(null, null);
        }

        // Removed at the end of the process that made it, after every other end (the suite's teardown may still make a
        // cache) and however it ends but by SIGKILL (harness ProcessEnd).
        ProcessEnd::folder($folder);
    }

    /**
     * The log lines of this process in the seam's own folder (the header): log_path set in the configuration and the
     * application, and every logger Joomla made before this made again there. The folder the process that adopts the
     * copies is handed (adopt()), or the run's own folder on a run of its own tables (IsolatedRun), or one made here,
     * removed when this process ends, after every other shutdown function, and only by it.
     *
     * @param string|null $folder The folder to write in, made by another process; null for this process's own.
     *
     * @throws \RuntimeException When the folder cannot be made.
     *
     * @since  3.0.0
     */
    private static function ownLog(?string $folder = null): void
    {
        // Once a process: a process that adopted its parent's folder keeps it when its first copy is made.
        if ($folder === null && self::$logFolder !== '') {
            return;
        }

        $config = Factory::getContainer()->get('config');

        if ($folder === null && class_exists('IsolatedRun', false) && IsolatedRun::site() !== null) {
            $folder = (string) $config->get('log_path');
        }

        if ($folder === null) {
            $folder = sys_get_temp_dir() . '/alfa-process-seam-log-' . getmypid() . '-' . bin2hex(random_bytes(4));

            if (!mkdir($folder, 0700, true) && !is_dir($folder)) {
                throw new \RuntimeException('the seam cannot make the run\'s log folder ' . $folder);
            }

            $made = $folder;
            ProcessEnd::folder($made);
        }

        self::$logFolder = $folder;
        $config->set('log_path', $folder);
        Factory::$application?->set('log_path', $folder);

        // A logger Joomla made before this keeps the folder it was made with: each is made again, in this folder.
        $log = (new \ReflectionProperty(\Joomla\CMS\Log\Log::class, 'instance'))->getValue();

        if ($log !== null) {
            (new \ReflectionProperty(\Joomla\CMS\Log\Log::class, 'loggers'))->setValue($log, []);
        }
    }

    /**
     * In a process a suite started: hold the copies its parent holds, with the same writes.
     *
     * Does nothing when the parent engaged no seam. A process may adopt before its application runs (a REST
     * request's, ApiCallWorker), when the extensions' classes are not yet known to the autoloader: they are made known
     * here as the application makes them known when it is built (ExtensionNamespaceMapper), for the copy of the
     * runner's slots names its gates. They are made known without asking the autoloader first: Composer's loader
     * remembers a class it could not find and never looks for it again, so a class asked for before the map is loaded
     * stays unknown after it (builds 78 and 79: every REST request of a suite holding the seam stopped here, before its
     * application, and answered nothing).
     *
     * @param DatabaseInterface $db The child's driver.
     *
     * @return void
     *
     * @since  1.14.0
     */
    public static function adopt(DatabaseInterface $db): void
    {
        $raw = getenv(self::ENV);

        if ($raw === false || $raw === '') {
            return;
        }

        $spec = json_decode($raw, true);

        if (!\is_array($spec) || (int) ($spec['base'] ?? 0) <= 0 || !\is_array($spec['writes'] ?? null)) {
            throw new \RuntimeException('the seam handed down by the parent cannot be read');
        }

        self::extensionClasses();

        self::$base = (int) $spec['base'];
        self::$adopted = true;

        // The cache of its own, and the log lines in its parent's folder, before the copies are made: the first copy
        // finds them set and makes neither again.
        self::ownCache();

        if ((string) ($spec['log'] ?? '') !== '') {
            self::ownLog(folder: (string) $spec['log']);
        }
        $rebuild = false;

        foreach ($spec['writes'] as $write) {
            switch ($write[0]) {
                case 'engage':
                    self::engage($db, (string) $write[1]);
                    break;
                case 'update':
                    self::write((string) $write[1], (array) $write[2], (array) $write[3], false);
                    break;
                case 'group':
                    self::insertGroup((int) $write[1], (string) $write[2], (int) $write[3]);
                    self::$groups = max(self::$groups, (int) $write[1] - self::$base);
                    $rebuild = true;
                    break;
                case 'insert':
                case 'delete':
                case 'column':
                    self::replay($write);
                    break;
                case 'readBack':
                    self::$readBack[(string) $write[1]] = true;
                    break;
                default:
                    throw new \RuntimeException('the seam handed down holds an unknown write: ' . $write[0]);
            }
        }

        if ($rebuild) {
            self::rebuildGroups();
        }

        // The child booted before it held the copies: what it read of these tables so far is dropped,
        // as if it had started after its parent's writes.
        foreach (array_keys(self::$tables) as $table) {
            self::refresh($table);
        }

        self::markReadStart();
        self::$writes = $spec['writes'];
        self::export();
    }

    /**
     * What this process holds, as a process the suite started states it in its answer, for its parent's adopted(): the
     * run's range and every table it holds a copy of.
     *
     * @return array{base: int, tables: list<string>} The range's first id (0 when it holds none) and the tables, sorted.
     *
     * @since  3.0.0
     */
    public static function adoption(): array
    {
        $tables = array_map('strval', array_keys(self::$tables));
        sort($tables);

        return ['base' => self::$base, 'tables' => $tables];
    }

    /**
     * In the suite: what the default seal refused in a process it started (DefaultSeal::refusals(), as the process said
     * it in its answer), counted by untouched() as this process's own refusals are, whether or not the process caught
     * them (build 95: a currency's delete over REST, its carts' repoint refused, answered 204 with a warning). Does
     * nothing when this process holds no copy.
     *
     * @param string       $process The process, as the count names it ('the request DELETE v1/alfa/currencies/7').
     * @param list<string> $lines   What it refused, each as its statement threw it.
     *
     * @since  3.0.0
     */
    public static function refusedIn(string $process, array $lines): void
    {
        if (self::$db === null) {
            return;
        }

        foreach ($lines as $line) {
            self::$refused[] = $process . ': ' . $line;
        }
    }

    /**
     * In the suite: a process it started holds the copies of every table this process holds, as its answer states
     * (adoption()). Does nothing when this process holds none.
     *
     * @param mixed $stated What the process stated (its adoption()), or null when it stated nothing.
     * @param string $process The process, as a failure names it ('the request GET v1/alfa/tasks').
     *
     * @return void
     *
     * @throws \RuntimeException When it did not hold them, naming the process and what it lacks; untouched() counts it.
     *
     * @since  3.0.0
     */
    public static function adopted(mixed $stated, string $process): void
    {
        if (self::$tables === []) {
            return;
        }

        $held = self::adoption();
        $said = \is_array($stated) ? $stated : [];
        $lacking = array_values(array_diff($held['tables'], array_map('strval', (array) ($said['tables'] ?? []))));
        $why = match (true) {
            !\is_array($stated) => 'it stated nothing of them',
            (int) ($said['base'] ?? 0) !== $held['base'] => 'it holds no copy of this run\'s',
            $lacking !== [] => 'it holds no copy of ' . implode(', ', $lacking),
            default => '',
        };

        if ($why !== '') {
            self::stray($process . ' did not hold the run\'s copies: ' . $why);
        }
    }

    /**
     * In the suite: a process it starts that is no Joomla process (a plain connection, a receiver) holds no copy, so
     * it may not name a table this process holds: what it ran there would run on the shop's real table. Does nothing
     * when this process holds none.
     *
     * @param string $process The process, as a failure names it ('the lock holder').
     * @param string ...$texts Its code and every statement or text it is handed.
     *
     * @return void
     *
     * @throws \RuntimeException When one names such a table, naming the process and the tables; untouched() counts it.
     *
     * @since  3.0.0
     */
    public static function plain(string $process, string ...$texts): void
    {
        if (self::$tables === []) {
            return;
        }

        $prefix = preg_quote((string) self::$db?->getPrefix(), '/');
        $named = array_values(array_filter(
            array_map('strval', array_keys(self::$tables)),
            static fn (string $table): bool => array_filter(
                $texts,
                static fn (string $text): bool => preg_match('/(?<![A-Za-z0-9_])(?:' . $prefix . '|#__)?' . preg_quote($table, '/') . '(?![A-Za-z0-9_])/', $text) === 1,
            ) !== [],
        ));

        if ($named !== []) {
            self::stray($process . ' holds no copy and names ' . implode(', ', $named) . ', which the run holds');
        }
    }

    /**
     * The driver opened a new connection: give it the copies again, with every write replayed.
     *
     * Runs inside the driver's connect(), before the statement that asked for
     * the connection: Joomla's own retry after a lost connection, or the first
     * statement after a deliberate disconnect, therefore runs on the copies. The
     * real tables are copied again as they stand now and the run's writes
     * applied in order; the statement the driver holds is prepared again on the
     * new connection. A failure here fails that statement.
     *
     * @param ConnectionEvent $event The driver's announcement.
     *
     * @return void
     *
     * @since  1.14.0
     */
    public static function reconnected(ConnectionEvent $event): void
    {
        $db = self::$db;

        if ($db === null || self::$restoring || $event->getDriver() !== $db || $db->getConnection() === self::$connection) {
            return;
        }

        self::$restoring = true;

        try {
            $held = $db->getQuery();
            self::$connection = $db->getConnection();
            self::$removedFrom = [];
            $db->setQuery('CREATE TEMPORARY TABLE ' . self::marker() . ' (run INT NOT NULL)')->execute();
            $db->setQuery('INSERT INTO ' . self::marker() . ' (run) VALUES (' . self::$base . ')')->execute();
            $rebuild = false;

            foreach (array_keys(self::$tables) as $table) {
                self::copy($table, false);
            }

            foreach (self::$writes as $write) {
                if ($write[0] === 'update') {
                    self::write((string) $write[1], (array) $write[2], (array) $write[3], false);
                } elseif ($write[0] === 'group') {
                    self::insertGroup((int) $write[1], (string) $write[2], (int) $write[3]);
                    $rebuild = true;
                } elseif (\in_array($write[0], ['insert', 'delete', 'column'], true)) {
                    self::replay($write);
                }
            }

            if ($rebuild) {
                self::rebuildGroups();
            }

            self::markReadStart();

            if ($held !== null && (string) $held !== '') {
                $db->setQuery($held);
            }
        } finally {
            self::$restoring = false;
        }
    }

    /**
     * Change rows of a table this process holds a copy of.
     *
     * @param string $table The table, engaged before.
     * @param array  $set   Column => value (null writes NULL).
     * @param array  $where Column => value, or column => list of values; every row when empty.
     *
     * @return int The rows changed.
     *
     * @since  1.14.0
     */
    public static function update(string $table, array $set, array $where): int
    {
        return self::write(self::name($table), $set, $where, true);
    }

    /**
     * A Joomla group in this process's group tree, under the given parent.
     *
     * The group is a row of the copy only, numbered from this run's range, and
     * the copy's tree is rebuilt by Joomla's own table the way storing a group
     * rebuilds it. The real tree is never written.
     *
     * @param string $title    The group's title.
     * @param int    $parentId The group above it.
     *
     * @return int The group's id.
     *
     * @since  1.14.0
     */
    public static function group(string $title, int $parentId): int
    {
        if ($parentId <= 0) {
            throw new \InvalidArgumentException('a group needs a parent');
        }

        if (self::$groups >= self::GROUP_IDS - 1) {
            throw new \RuntimeException('this run made more groups than its range holds');
        }

        $id = self::$base + ++self::$groups;
        self::insertGroup($id, $title, $parentId);
        self::rebuildGroups();
        self::$writes[] = ['group', $id, $title, $parentId];
        self::export();

        return $id;
    }

    /**
     * One row in a copy, numbered from this run's range.
     *
     * The row is recorded under the column the table numbers it in (id, or extension_id for #__extensions), so a
     * child or a new connection writes it again with the same number.
     *
     * @param string $table The table, engaged before; it numbers its rows itself (an AUTO_INCREMENT column).
     * @param array  $row   Column => value (null writes NULL), without that column.
     *
     * @return int The row's number.
     *
     * @since  1.14.0
     */
    public static function insert(string $table, array $row): int
    {
        $table = self::name($table);
        self::requireCopy($table);
        $serial = self::$serials[$table] ?? '';

        if ($serial === '') {
            throw new \LogicException('the table ' . $table . ' numbers no row itself: write its rows with link()');
        }

        if ($row === [] || \array_key_exists($serial, $row)) {
            throw new \InvalidArgumentException('a row of a copy names its columns and takes its ' . $serial . ' from the run\'s range');
        }

        $id = self::insertRow($table, $row);

        if ($id <= self::$base) {
            throw new \RuntimeException('the row written to the copy of ' . $table . ' was not numbered from this run\'s range');
        }

        self::$writes[] = ['insert', $table, [$serial => $id] + $row];
        self::export();

        return $id;
    }

    /**
     * One row in a copy of a table that has no id of its own (a scope pivot, a per-language name row).
     *
     * The row must name a row of this run's range in one of its columns, so it can
     * only ever belong to a row the copy numbered; it is replayed like insert().
     *
     * @param string $table The table, engaged before.
     * @param array  $row   Column => value (null writes NULL), one value an id of this run's range.
     *
     * @return void
     *
     * @since  1.14.0
     */
    public static function link(string $table, array $row): void
    {
        $table = self::name($table);
        $ours = array_filter(
            $row,
            static fn ($value): bool => \is_int($value) && self::$base > 0 && $value > self::$base && $value < self::$base + self::RANGE,
        );

        if ($row === [] || \array_key_exists(self::$serials[$table] ?? 'id', $row) || $ours === []) {
            throw new \InvalidArgumentException('a linked row of a copy names a row of this run\'s range and takes no id of its own');
        }

        self::insertRow($table, $row);
        self::$writes[] = ['insert', $table, $row];
        self::export();
    }

    /**
     * Remove rows of a table this process holds a copy of.
     *
     * @param string $table The table, engaged before.
     * @param array  $where Column => value, or column => list of values; never empty.
     *
     * @return int The rows removed.
     *
     * @since  1.14.0
     */
    public static function delete(string $table, array $where): int
    {
        $table = self::name($table);

        if ($where === []) {
            throw new \InvalidArgumentException('a removal names the rows it removes');
        }

        $removed = self::removeRows($table, $where);
        self::$writes[] = ['delete', $table, $where];
        self::export();

        return $removed;
    }

    /**
     * Add a column to a copy, never to the shop's table.
     *
     * Refused unless this process holds a copy of the table and the name
     * answers with it, and inside a transaction, which the server would commit.
     *
     * @param string $table      The table, engaged before.
     * @param string $column     The new column's name.
     * @param string $definition Its type and default, e.g. 'int(11) DEFAULT NULL'.
     *
     * @return void
     *
     * @since  1.14.0
     */
    public static function column(string $table, string $column, string $definition): void
    {
        $table = self::name($table);

        if (!preg_match('/^[a-z0-9_]+$/', $column) || !preg_match('/^[A-Za-z0-9_(), ]+$/', $definition)) {
            throw new \InvalidArgumentException('not a column definition: ' . $column . ' ' . $definition);
        }

        self::requireCopy($table);
        self::refuseInTransaction();
        self::addColumn($table, $column, $definition);
        self::$writes[] = ['column', $table, $column, $definition];
        self::export();
    }

    /**
     * Run one operation under a monitor of the suite's own (a statement made to fail, the statements recorded), in the
     * place of the monitor the driver holds, and hand that one back however the operation ends: the seam's watch over
     * this process's statements, where the seam holds copies (the header). A null monitor runs the operation as it is.
     * The session's copy comes first (DefaultSeal::session()), then the seam's seal while sealed, which refuses and
     * counts as outside the operation, then the default seal (DefaultSeal::statement()), then the suite's monitor: no
     * statement of the operation goes unjudged, none is refused twice, and the session's copy is made when the
     * operation's first statement names #__session (build 92: places-reads' session started inside an operation the
     * suite watched, no copy was made, and the seam's seal refused the session's row; build 93: the default seal judged
     * first and threw where the seam refuses and counts, PS14).
     *
     * @template T
     *
     * @param DatabaseDriver $db The process's driver.
     * @param QueryMonitorInterface|null $monitor The suite's monitor.
     * @param callable(): T $work The operation.
     *
     * @return T What the operation returned; what it threw is thrown on.
     *
     * @since  3.0.0
     */
    public static function monitored(DatabaseDriver $db, ?QueryMonitorInterface $monitor, callable $work): mixed
    {
        if ($monitor === null) {
            return $work();
        }

        $found = $db->getMonitor();
        // The default seal first, then the seam's seal while sealed, before the suite's monitor sees each statement.
        $db->setMonitor(new class ($monitor, $db, self::$sealed) implements QueryMonitorInterface {
            /**
             * @param QueryMonitorInterface $suite  The suite's monitor.
             * @param DatabaseDriver        $db     The driver, as the default seal knows it.
             * @param bool                  $sealed Whether the seam's seal judges the operation's statements.
             */
            public function __construct(private readonly QueryMonitorInterface $suite, private readonly DatabaseDriver $db, private readonly bool $sealed)
            {
            }

            /**
             * @param string     $sql         The statement, its prefix replaced.
             * @param array|null $boundParams Its bound values.
             */
            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                // The session's copy first; then, while sealed, the seam's seal, which refuses and counts what it
                // refuses (untouched()), as outside the operation; then the default seal, which judges what the seam's
                // seal let or did not judge; then the suite's monitor. A statement is refused once, by one judge.
                DefaultSeal::session(connection: $this->db, sql: $sql);

                if ($this->sealed) {
                    ProcessSeam::guard($sql);
                }

                DefaultSeal::statement(connection: $this->db, sql: $sql);
                $this->suite->startQuery($sql, $boundParams);
            }

            /**
             * The statement ran.
             */
            public function stopQuery(): void
            {
                $this->suite->stopQuery();
            }
        });

        try {
            return $work();
        } finally {
            $db->setMonitor($found);
        }
    }

    /**
     * What differs, in the real tables, from what they held when this process copied them, and is the run's.
     *
     * Every real row that existed when the copy was made is read again on the
     * seam's own connection. A changed row is counted when the change is the
     * run's (attribution()); every other change, and every row gone, is printed
     * as an ENV line naming the table, the row and the columns, and is not
     * counted (the rule in the header), unless a process of the run did not
     * hold the copies (adopted(), plain()): that process is counted, and so is
     * every such change and row gone. A table the shop writes on its own is
     * not read this way. No real row may carry an id of this run's range. Rows
     * other processes add meanwhile are not this run's and are not compared.
     *
     * @return string[] One line per difference counted; empty when none is.
     *
     * @since  1.14.0
     */
    public static function untouched(): array
    {
        $differences = [];
        $environment = [];

        foreach (self::$strays as $stray) {
            $differences[] = 'a process of the run: ' . $stray . '; what it wrote in those tables reached the shop';
        }

        // What the seal refused never ran; it is counted all the same, as a write of the run outside its copies.
        array_push($differences, ...self::$refused);

        // Without the proof that every process of the run held the copies, a change that names no one may be the run's.
        $unproven = self::$strays === [] ? null : 'and a process of the run did not hold the copies, so it may be its';

        if (self::$watcher !== null && self::$db?->getMonitor() !== self::$watcher) {
            $differences[] = 'this process\'s statements are no longer watched: a monitor set over the seam\'s was not handed back, so the shop\'s foreign keys may not have held in its copies';
        }

        [$since, $known] = self::$window ?? ['', 0];
        $prefix = self::real()->getPrefix();

        foreach (self::$snapshots as $table => [$keys, $sums]) {
            if ($sums !== null) {
                $renumbered = 0;

                foreach ($sums->differences(db: self::real(), table: '#__' . $table) as ['kind' => $kind, 'key' => $key, 'row' => $row, 'columns' => $columns]) {
                    if ($kind === 'gone') {
                        $stock = self::stock($table, 'removed');

                        if ($stock !== null) {
                            $differences[] = $table . ' ' . $key . ': gone from the shop while the run ran: ' . $stock;
                        } elseif ($unproven !== null) {
                            $differences[] = $table . ' ' . $key . ': gone from the shop while the run ran, ' . $unproven;
                        } else {
                            $environment[] = $table . ' ' . $key . ': gone from the shop while the run ran, by another writer: every process of the run held the copies';
                        }

                        continue;
                    }

                    if (array_diff($columns, ['lft', 'rgt']) === []) {
                        $renumbered++;

                        continue;
                    }

                    $what = $table . ' ' . $key . ': ' . implode(', ', $columns) . ' changed in the shop';
                    $why = self::attribution($row);

                    if ($why !== null) {
                        $differences[] = $what . ' by the run (' . $why . ')';

                        continue;
                    }

                    $author = ShopChanges::authorOf(row: $row, since: $since, known: $known);
                    $named = \is_array($author) ? 'by ' . ShopChanges::userName(self::real(), $author[0]) . ' at ' . $author[1] . ' UTC' : null;
                    $stock = self::stock($table, 'changed', $columns);

                    if ($stock !== null) {
                        $differences[] = $what . ' while the run ran: ' . $stock . '; ' . ($named ?? 'no one is named on it');

                        continue;
                    }

                    if ($unproven !== null) {
                        $differences[] = $what . ' while the run ran, ' . $unproven;

                        continue;
                    }

                    $environment[] = $what . ' while the run ran, not by the run: '
                        . ($named ?? 'nothing on the row names the run (the shop\'s own work names no one)');
                }

                if ($renumbered > 0) {
                    $environment[] = $table . ': ' . $renumbered . ' row(s) renumbered in the tree (lft, rgt) while the run ran, by a row added or removed elsewhere in it; nothing else of them changed';
                }
            }

            if (\count($keys) === 1) {
                $ours = (int) self::real()->setQuery(
                    'SELECT COUNT(*) FROM ' . self::real()->quoteName('#__' . $table) . ' WHERE ' . self::real()->quoteName($keys[0])
                    . ' BETWEEN ' . self::$base . ' AND ' . (self::$base + self::RANGE - 1),
                )->loadResult();

                if ($ours > 0) {
                    $differences[] = $table . ': ' . $ours . ' row(s) of this run\'s id range in the shop';
                }
            }
        }

        foreach ($environment as $line) {
            echo '  ENV   ', $line, "\n";
        }

        self::release();

        return $differences;
    }

    /**
     * What this process wrote to the tables read back (the header): every row of the runner's queue, the work it owes,
     * its bells, its slots and its own rows, and of every table the suite named with readBack(), that is new, changed
     * or gone since its copies were complete (with its parent's writes, in a process the suite started). A process the
     * suite started answers it, as its parent never reads its copies.
     *
     * @return array<string, array<string, array<string, mixed>|null>> Table => the row's key => the row, or null for a
     *                                                                  row gone; none when this process holds no copy.
     *
     * @since  3.0.0
     */
    public static function runnerWrites(): array
    {
        $writes = [];

        foreach (self::readTables() as $table) {
            if (!isset(self::$tables[$table])) {
                continue;
            }

            self::assertConnection();
            $began = self::$readStart[$table] ?? [];
            $now = self::rowsOn(self::$db, $table, self::keys($table));
            $writes[$table] = array_filter(
                $now,
                static fn (array $row, int|string $key): bool => ($began[(string) $key] ?? null) !== md5(serialize($row)),
                ARRAY_FILTER_USE_BOTH,
            ) + array_fill_keys(array_map('strval', array_keys(array_diff_key($began, $now))), null);
        }

        return $writes;
    }

    /**
     * Hold in this process's copy of a table read back the rows a process the suite started reported writing there
     * (runnerWrites(), in its answer), so the processes started after it begin from them, as they would from the
     * shop's tables: a row the copy holds is changed to the reported one, a row it does not hold is added, a row
     * reported gone is removed. Handed down like the suite's own writes.
     *
     * @param array  $written What the process reported: table => the row's key => the row.
     * @param string $table   A table read back: one of the runner's (RUNNER_EMPTY, RUNNER_WHOLE), engaged with the
     *                        first copy, or one the suite named with readBack().
     * @param array  $keys    The rows to hold, by their keys as reported ('12', or a name); every reported row when empty.
     *
     * @return int The rows held.
     *
     * @since  3.0.0
     */
    public static function carry(array $written, string $table, array $keys = []): int
    {
        $table = self::name($table);

        if (!\in_array($table, self::readTables(), true)) {
            throw new \LogicException('only what a process wrote to a table read back (the runner\'s, or one named with readBack()) is carried: ' . $table);
        }

        self::requireCopy($table);
        $db = self::$db;
        $columns = self::keys($table);
        $wanted = array_map('strval', $keys);
        $held = 0;

        foreach ((array) ($written[$table] ?? []) as $key => $row) {
            if ($wanted !== [] && !\in_array((string) $key, $wanted, true)) {
                continue;
            }

            $parts = explode('/', (string) $key);

            if (\count($parts) !== \count($columns)) {
                throw new \InvalidArgumentException('the reported key ' . $key . ' of ' . $table . ' is not one of its rows');
            }

            $where = array_combine($columns, $parts);

            if ($row === null) {
                self::removeRows($table, $where);
                self::$writes[] = ['delete', $table, $where];
                self::export();
                $held++;

                continue;
            }

            $row = array_diff_key((array) $row, array_flip(self::$generated[$table] ?? []));
            $present = (int) $db->setQuery(
                'SELECT COUNT(*) FROM ' . $db->quoteName('#__' . $table) . ' AS t, ' . self::marker() . ' AS m' . self::conditions($db, $where, 't.'),
            )->loadResult() > 0;
            $set = array_diff_key($row, $where);

            if (!$present) {
                self::insertRow($table, $row);
                self::$writes[] = ['insert', $table, $row];
                self::export();
            } elseif ($set !== []) {
                self::write($table, $set, $where, true);
            }

            $held++;
        }

        return $held;
    }

    /**
     * Name tables this process holds, beside the runner's, whose rows the processes the suite starts write and the
     * suite reads (the header): each such process answers what it wrote there (runnerWrites()), and the suite holds it
     * with carry(). Handed down like the suite's writes, so a process the suite starts answers them too.
     *
     * @param string ...$tables Tables engaged before, without the prefix ('alfa_currencies') or with #__.
     *
     * @return void
     *
     * @since  3.0.0
     */
    public static function readBack(string ...$tables): void
    {
        foreach ($tables as $table) {
            $table = self::name($table);
            self::requireCopy($table);

            if (\in_array($table, self::readTables(), true)) {
                continue;
            }

            self::$readBack[$table] = true;
            self::$writes[] = ['readBack', $table];
            self::$readStart[$table] = self::digests($table);
        }

        self::export();
    }

    /**
     * From here until unseal(), this process writes only what it holds: a statement that would write a table it holds
     * no copy of, or lock rows of one, is refused before it runs (the header, THE SEAL).
     *
     * @throws \LogicException When the process holds no copy yet: engage() first.
     *
     * @since  3.0.0
     */
    public static function seal(): void
    {
        if (self::$db === null || self::$watcher === null) {
            throw new \LogicException('the seam seals a process that holds copies: engage() first');
        }

        // The process's session starts when its work asks for it, sealed or not: its row is in the default seal's copy of
        // #__session, the process's own (harness DefaultSeal), which DefaultSeal::lets() names.
        self::$sealed = true;
    }

    /**
     * Whether this process is sealed (seal(), until unseal()): it writes only the tables it holds a copy of.
     *
     * @return bool
     *
     * @since  3.0.0
     */
    public static function sealed(): bool
    {
        return self::$sealed;
    }

    /**
     * The seam's seal ends: from here this process writes what it holds and its own as before, and the default seal
     * (harness DefaultSeal), which does not end, still refuses every table of the shop's it does not own.
     *
     * @since  3.0.0
     */
    public static function unseal(): void
    {
        self::$sealed = false;
    }

    /**
     * The tables a statement writes or locks rows of, by name with the prefix, a name inside a string aside: the one
     * definition, DefaultSeal::reaches(), which the record of the default seal reads as well.
     *
     * @param string $sql    The statement, its prefix replaced.
     * @param string $prefix The site's table prefix.
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    public static function reaches(string $sql, string $prefix): array
    {
        return DefaultSeal::reaches(sql: $sql, prefix: $prefix);
    }

    /**
     * What the seam holds on its connection, for the one rule of what a connection may write (DefaultSeal::lets()):
     * the connection, its prefix, whether it is copying, its copies by name without the prefix, and the temporary
     * tables made on it. Null while the process holds no copy.
     *
     * @return array{connection: DatabaseDriver, prefix: string, copying: bool, tables: array<string, true>, temporary: array<string, true>}|null
     *
     * @since  3.0.0
     */
    public static function holding(): ?array
    {
        if (self::$db === null) {
            return null;
        }

        return [
            'connection' => self::$db, 'prefix' => (string) self::$db->getPrefix(), 'copying' => self::$copying,
            'tables' => self::$tables, 'temporary' => self::$temporary,
        ];
    }

    /**
     * Whether this process holds a copy of the table: its reads and writes of it reach the copy, not the shop's.
     *
     * @param string $table The table, without the prefix ('users') or with #__.
     *
     * @return bool
     *
     * @since  3.0.0
     */
    public static function holds(string $table): bool
    {
        return isset(self::$tables[self::name($table)]);
    }

    /**
     * The first id of a range for a run to number its rows from, one of 10,000 drawn at random: the one rule of it, for
     * the seam's copies and for the tables of an IsolatedRun. Copies a process holds of a run's own tables take a range
     * above the run's: a copy holds the run's rows, so its counter never goes below theirs, and from a range below it
     * would number its own in the run's.
     *
     * @return int
     *
     * @since  3.0.0
     */
    public static function range(): int
    {
        $run = self::runBase();
        $first = $run === 0 ? 0 : intdiv($run - self::RANGES, self::RANGE) + 1;

        // The last of them is never a run's, so one is always above it.
        return self::RANGES + random_int($first, $run === 0 ? 9_998 : 9_999) * self::RANGE;
    }

    /** The first id of the range of the IsolatedRun this process is on; 0 when it is on none. */
    private static function runBase(): int
    {
        return class_exists('IsolatedRun', false) ? IsolatedRun::base() : 0;
    }

    /**
     * The first id of this run's range: every row a copy numbers is above it.
     *
     * @return int
     *
     * @since  1.14.0
     */
    public static function base(): int
    {
        return self::$base;
    }

    /**
     * The per-language tables of a table (its names, one table a content language: alfa_payments_en_gb), with their
     * columns. Read before the table's copies are made, as a suite engages them: a listing of tables never shows a
     * copy.
     *
     * @param DatabaseInterface $db   The process's driver.
     * @param string            $base The table, without the prefix ('alfa_payments').
     *
     * @return array<string, string[]> Table (without the prefix) => its columns.
     *
     * @throws \RuntimeException When the table has none.
     *
     * @since  3.0.0
     */
    public static function languageTables(DatabaseInterface $db, string $base): array
    {
        $prefix = $db->getPrefix();
        $tables = [];
        $like = str_replace('_', '\\_', $prefix . $base . '_') . '%';

        foreach ($db->setQuery('SHOW TABLES LIKE ' . $db->quote($like))->loadColumn() ?: [] as $table) {
            $name = substr((string) $table, \strlen($prefix));

            if (preg_match('/^' . preg_quote($base, '/') . '_[a-z]{2,3}_[a-z]{2,3}$/', $name)) {
                $tables[$name] = array_column($db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName((string) $table))->loadAssocList() ?: [], 'Field');
            }
        }

        if ($tables === []) {
            throw new \RuntimeException('no name table of ' . $base . ' was found');
        }

        return $tables;
    }

    /**
     * The shop's own definition of a table, read on the seam's own connection.
     *
     * SHOW CREATE TABLE of the real table, whatever this process holds, without
     * its AUTO_INCREMENT counter: other processes move that by adding rows, and
     * it is not part of the definition.
     *
     * @param string $table The table, without the prefix.
     *
     * @return string
     *
     * @since  1.14.0
     */
    public static function shopSchema(string $table): string
    {
        $real = self::real();
        $created = (string) ($real->setQuery('SHOW CREATE TABLE ' . $real->quoteName('#__' . self::name($table)))->loadRow()[1] ?? '');
        self::release();

        return (string) preg_replace('/\sAUTO_INCREMENT=\d+/', '', $created);
    }

    /**
     * Change rows of a copy; a write of the suite's own is handed down to its children.
     *
     * @since  1.14.0
     */
    private static function write(string $table, array $set, array $where, bool $remember): int
    {
        if (!isset(self::$tables[$table])) {
            throw new \LogicException('the table ' . $table . ' has no copy in this process: engage it first');
        }

        if ($set === []) {
            throw new \InvalidArgumentException('nothing to write');
        }

        self::assertConnection();
        $db = self::$db;

        $assign = [];

        foreach ($set as $column => $value) {
            $assign[] = 't.' . $db->quoteName($column) . ' = ' . ($value === null ? 'NULL' : $db->quote((string) $value));
        }

        $sql = 'UPDATE ' . $db->quoteName('#__' . $table) . ' AS t, ' . self::marker() . ' AS m SET ' . implode(', ', $assign)
            . self::conditions($db, $where, 't.');
        $db->setQuery($sql)->execute();
        $changed = (int) $db->getAffectedRows();

        if ($remember) {
            self::$writes[] = ['update', $table, $set, $where];
            self::export();
        }

        return $changed;
    }

    /**
     * One group row in the copy, written only where the copy is.
     *
     * @since  1.14.0
     */
    private static function insertGroup(int $id, string $title, int $parentId): void
    {
        if (!isset(self::$tables['usergroups'])) {
            throw new \LogicException('the group tree has no copy in this process: engage usergroups first');
        }

        self::assertConnection();
        $db = self::$db;
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName('#__usergroups') . ' (id, parent_id, lft, rgt, title) SELECT '
            . $id . ', ' . $parentId . ', 0, 0, ' . $db->quote($title) . ' FROM ' . self::marker(),
        )->execute();

        if ((int) $db->getAffectedRows() !== 1) {
            throw new \RuntimeException('the group "' . $title . '" was not written to the copy');
        }
    }

    /**
     * One row in a copy, written only where the copy is.
     *
     * @since  1.14.0
     */
    private static function insertRow(string $table, array $row): int
    {
        self::requireCopy($table);
        $db = self::$db;
        $values = array_map(static fn ($value): string => $value === null ? 'NULL' : $db->quote((string) $value), array_values($row));
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName('#__' . $table) . ' (' . implode(', ', array_map([$db, 'quoteName'], array_keys($row))) . ')'
            . ' SELECT ' . implode(', ', $values) . ' FROM ' . self::marker(),
        )->execute();

        if ((int) $db->getAffectedRows() !== 1) {
            throw new \RuntimeException('the row was not written to the copy of ' . $table);
        }

        return (int) $db->insertid();
    }

    /**
     * Rows of a copy removed, only where the copy is.
     *
     * @since  1.14.0
     */
    private static function removeRows(string $table, array $where): int
    {
        self::requireCopy($table);
        $db = self::$db;
        $db->setQuery(
            'DELETE t FROM ' . $db->quoteName('#__' . $table) . ' AS t, ' . self::marker() . ' AS m' . self::conditions($db, $where, 't.'),
        )->execute();

        return (int) $db->getAffectedRows();
    }

    /**
     * A column of a copy, added only when the name answers with the copy.
     *
     * @since  1.14.0
     */
    private static function addColumn(string $table, string $column, string $definition): void
    {
        self::requireCopy($table);
        $db = self::$db;
        $name = $db->quoteName('#__' . $table);
        $created = (string) ($db->setQuery('SHOW CREATE TABLE ' . $name)->loadRow()[1] ?? '');

        if (!preg_match('/^CREATE\s+TEMPORARY\s+TABLE\b/i', $created)) {
            throw new \RuntimeException('the name ' . $table . ' does not answer with this process\'s copy: no column is added');
        }

        $db->setQuery('ALTER TABLE ' . $name . ' ADD COLUMN ' . $db->quoteName($column) . ' ' . $definition)->execute();
    }

    /**
     * Apply a recorded row or column write again, on a new connection or in a child.
     *
     * @since  1.14.0
     */
    private static function replay(array $write): void
    {
        match ($write[0]) {
            'insert' => self::insertRow((string) $write[1], (array) $write[2]),
            'delete' => self::removeRows((string) $write[1], (array) $write[2]),
            'column' => self::addColumn((string) $write[1], (string) $write[2], (string) $write[3]),
            default => throw new \LogicException('the seam records no write of the kind ' . var_export($write[0], true)),
        };
    }

    /**
     * Refuse a table this process holds no copy of, or a connection that no longer holds them.
     *
     * @since  1.14.0
     */
    private static function requireCopy(string $table): void
    {
        if (!isset(self::$tables[$table])) {
            throw new \LogicException('the table ' . $table . ' has no copy in this process: engage it first');
        }

        self::assertConnection();
    }

    /**
     * Number the copy's tree again, as storing a group does.
     *
     * @since  1.14.0
     */
    private static function rebuildGroups(): void
    {
        self::assertConnection();

        if ((new Usergroup(self::$db))->rebuild() === false) {
            throw new \RuntimeException('the copy of the group tree could not be numbered');
        }
    }

    /**
     * Drop what this process remembers of a table it changed.
     *
     * @since  1.14.0
     */
    private static function refresh(string $table): void
    {
        switch ($table) {
            case 'assets':
                Access::clearStatics();
                break;
            case 'usergroups':
                Access::clearStatics();
                (new \ReflectionProperty(UserGroupsHelper::class, 'instance'))->setValue(null, null);
                break;
            case 'extensions':
                $plugins = new \ReflectionProperty(PluginHelper::class, 'plugins');
                $plugins->setValue(null, null);

                foreach (['Alfa\\Component\\Alfa\\Administrator\\Service\\Cart\\CommercialPlugins',
                    'Alfa\\Component\\Alfa\\Administrator\\Service\\Cart\\OperatorPaymentPolicy'] as $memo) {
                    if (class_exists($memo)) {
                        $memo::forget();
                    }
                }

                Components::set([]);

                break;
        }
    }

    /**
     * Copy one table under its own name, for this connection. The copy of the runner's queue, the work it owes, the
     * receivers it goes to and its bells holds none of the shop's rows, the runner's gates are shut in the copy of its
     * slots, and the columns BLANKED names are blank in the rows it says (the header).
     *
     * @since  1.14.0
     */
    private static function copy(string $table, bool $snapshot = true): void
    {
        $db = self::$db;
        $keys = self::foreignKeysOf($table);
        $base = $db->quoteName('#__' . $table);
        $stage = $db->quoteName('#__alfa_process_seam_stage');
        $columns = [];
        $fields = [];
        $serial = '';

        self::$generated[$table] = [];

        foreach ($db->setQuery('SHOW COLUMNS FROM ' . $base)->loadAssocList() as $column) {
            if (stripos((string) $column['Extra'], 'GENERATED') === false) {
                $columns[] = $db->quoteName($column['Field']);
                $fields[] = (string) $column['Field'];
            } else {
                self::$generated[$table][] = (string) $column['Field'];
            }

            if (stripos((string) $column['Extra'], 'auto_increment') !== false) {
                $serial = (string) $column['Field'];
            }
        }

        $list = implode(', ', $columns);
        $db->setQuery('CREATE TEMPORARY TABLE ' . $stage . ' LIKE ' . $base)->execute();

        // The shop's rows, but the runner's tables held empty, each column as BLANKED says (the header). The one statement
        // of the seam's that reads a table it does not hold yet, outside any transaction (engage() and a reconnection),
        // so its shared locks last the statement: the seal lets it through.
        if (!\in_array($table, [...self::RUNNER_EMPTY, ...self::EVENTS_EMPTY], true)) {
            self::$copying = true;

            try {
                $db->setQuery('INSERT INTO ' . $stage . ' (' . $list . ') SELECT ' . self::selected(table: $table, columns: $fields) . ' FROM ' . $base)->execute();
            } finally {
                self::$copying = false;
            }
        }

        $copied = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $stage)->loadResult();
        $db->setQuery('CREATE TEMPORARY TABLE ' . $base . ' LIKE ' . $stage)->execute();
        $db->setQuery('INSERT INTO ' . $base . ' (' . $list . ') SELECT ' . $list . ' FROM ' . $stage)->execute();
        $db->setQuery('DROP TEMPORARY TABLE ' . $stage)->execute();
        // A copy is a table this process holds (self::$tables), not a temporary table it made: once taken out of the
        // copies, its name is the shop's again and the seal refuses it (build 88: PS17 and PS18, the shop's registry
        // written after its copy was dropped).
        unset(self::$temporary[$db->replacePrefix('#__' . $table)], self::$temporary[$db->replacePrefix('#__alfa_process_seam_stage')]);

        // From here on the name must answer with the copy, or nothing below may run.
        $created = (string) ($db->setQuery('SHOW CREATE TABLE ' . $base)->loadRow()[1] ?? '');

        if (!preg_match('/^CREATE\s+TEMPORARY\s+TABLE\b/i', $created)) {
            throw new \RuntimeException('the name ' . $table . ' does not answer with this process\'s copy');
        }

        if ((int) $db->setQuery('SELECT COUNT(*) FROM ' . $base)->loadResult() !== $copied) {
            throw new \RuntimeException('the copy of ' . $table . ' is not whole');
        }

        // Held from the moment the name answers with the whole copy: the seam's own steps on it below (its counter,
        // the runner's gates) are writes to a table it holds (build 89: held only once copy() returned, the counter's
        // ALTER TABLE was refused by the seal in every suite that held Joomla's users while sealed).
        self::$tables[$table] = true;

        if ($keys !== []) {
            self::$foreignKeys[$table] = $keys;
        }

        if ($serial !== '') {
            $db->setQuery('ALTER TABLE ' . $base . ' AUTO_INCREMENT = ' . (self::$base + self::GROUP_IDS))->execute();
            self::$serials[$table] = $serial;
        }

        // The runner's gates, shut in the copy: no request of the run opens one, so none ticks the runner after its
        // answer (the header).
        if ($table === self::SLOTS) {
            self::shutGates(db: $db, table: '#__' . $table);
        }

        if ($snapshot && !self::$adopted) {
            self::$window ??= ShopChanges::window(self::real());
            $keys = self::keys($table);
            // A table judged by this run's id range only (untouched()): its rows are not kept. Every other is kept by
            // its key and a checksum of each column, in the database (RowSums).
            self::$snapshots[$table] = [$keys, self::rangeOnly($table, self::real()->getPrefix()) ? null : RowSums::take(
                db: self::real(),
                from: '#__' . $table,
                keys: $keys,
                columns: array_column(self::real()->setQuery('SHOW COLUMNS FROM ' . self::real()->quoteName('#__' . $table))->loadAssocList() ?: [], 'Field'),
            )];
        }
    }

    /**
     * The primary key columns of a table; all its columns when it has none.
     *
     * @since  1.14.0
     */
    private static function keys(string $table): array
    {
        $real = self::real();
        $keys = array_column($real->setQuery(
            'SHOW KEYS FROM ' . $real->quoteName('#__' . $table) . " WHERE Key_name = 'PRIMARY'",
        )->loadAssocList() ?: [], 'Column_name');

        return $keys !== [] ? $keys : array_column($real->setQuery('SHOW COLUMNS FROM ' . $real->quoteName('#__' . $table))->loadAssocList(), 'Field');
    }

    /**
     * Whether untouched() judges a table by this run's id range alone: one the shop writes on its own
     * (BackgroundTables), or one the seam holds empty, whose real rows the run never reads.
     *
     * @since  3.0.0
     */
    private static function rangeOnly(string $table, string $prefix): bool
    {
        return BackgroundTables::owns(table: $table, prefix: $prefix) || \in_array($table, [...self::RUNNER_EMPTY, ...self::EVENTS_EMPTY], true);
    }

    /**
     * Each row of the tables read back as this process's copies hold them now, so runnerWrites() says only what it
     * writes after: called once its copies are complete (the first engage(), the end of adopt(), a reconnection).
     *
     * @since  3.0.0
     */
    private static function markReadStart(): void
    {
        foreach (self::readTables() as $table) {
            if (isset(self::$tables[$table])) {
                self::$readStart[$table] = self::digests($table);
            }
        }
    }

    /**
     * The tables read back: the runner's, then the ones the suite named (readBack()).
     *
     * @return list<string>
     *
     * @since  3.0.0
     */
    private static function readTables(): array
    {
        return [...self::RUNNER_EMPTY, ...self::RUNNER_WHOLE, ...array_keys(self::$readBack)];
    }

    /**
     * Each row of a copy, by its key, as a digest.
     *
     * @return array<string, string>
     *
     * @since  3.0.0
     */
    private static function digests(string $table): array
    {
        return array_map(static fn (array $row): string => md5(serialize($row)), self::rowsOn(self::$db, $table, self::keys($table)));
    }

    /**
     * Every row of a copy this process holds of a table read back (its runner's tables, and the ones the suite named),
     * by its key ('12', or '3/7' for a key of two columns). The real tables are never read this way (RowSums).
     *
     * @return array<string, array<string, mixed>>
     *
     * @since  1.14.0
     */
    private static function rowsOn(DatabaseInterface $db, string $table, array $keys): array
    {
        $rows = [];

        foreach ($db->setQuery('SELECT * FROM ' . $db->quoteName('#__' . $table))->loadAssocList() ?: [] as $row) {
            $rows[implode('/', array_map(static fn (string $column): string => (string) $row[$column], $keys))] = $row;
        }

        return $rows;
    }

    /**
     * A process of the run that did not hold the copies: kept for untouched() and thrown.
     *
     * @param string $why The process and what it lacked.
     *
     * @return never
     *
     * @throws \RuntimeException Always.
     *
     * @since  3.0.0
     */
    private static function stray(string $why): never
    {
        self::$strays[] = $why;

        throw new \RuntimeException('ProcessSeam: ' . $why . '; what it writes there reaches the shop\'s real rows');
    }

    /**
     * A shop product's stock: per table, the columns that hold it, or null when the whole row does (a stock record, a
     * reservation). A change of it counts against a run whoever it names, though nothing on it names the run
     * (attribution()): tests never consume the shop's stock, and there a false red is acceptable where a missed one is
     * not. untouched() and ShopChanges judge by it alike (stock()).
     */
    public const STOCK = [
        'alfa_items' => ['stock', 'available_quantity'],
        'alfa_item_combinations' => ['stock', 'available_quantity'],
        'alfa_inventory_stock' => null,
        'alfa_inventory_reservations' => null,
    ];

    /**
     * Why a row's change is a change of a shop product's stock (STOCK), which counts whoever made it; null when it is
     * not. Every row added, changed or gone of a table whose whole row is stock; a changed row of another whose stock
     * columns moved.
     *
     * @param string       $table The table, without the prefix.
     * @param string       $kind  added, changed or removed.
     * @param list<string> $moved The columns of a changed row that moved.
     *
     * @return string|null
     *
     * @since  3.0.0
     */
    public static function stock(string $table, string $kind, array $moved = []): ?string
    {
        if (!\array_key_exists($table, self::STOCK)) {
            return null;
        }

        $columns = self::STOCK[$table];

        if ($columns === null) {
            return 'a shop product\'s stock (' . $table . '), which counts whoever changes it';
        }

        $stock = $kind === 'changed' ? array_values(array_intersect($columns, $moved)) : [];

        return $stock === [] ? null : 'a shop product\'s stock (' . $table . ' ' . implode(', ', $stock) . '), which counts whoever changes it';
    }

    /**
     * Whether a change of a real row is this run's, and why: the one rule untouched() counts a change of a table this
     * process holds by (the header), and ShopChanges a changed row by. The row names an id of this run's range in any
     * column, as a number or inside a text (a setting that names a group of the copy), or it names a record the run
     * made or a user the run acted as or made (ShopChanges::namesRun()). The range is the copies', or in a process
     * that holds none the one its IsolatedRun numbers its tables from; a process on neither has none.
     *
     * @param array<string, mixed> $row The real row as it is now.
     *
     * @return string|null Why the change is the run's; null when nothing on the row names the run.
     *
     * @since  3.0.0
     */
    public static function attribution(array $row): ?string
    {
        $base = self::$base ?: self::runBase();

        if ($base > 0) {
            foreach ($row as $column => $value) {
                if (\is_scalar($value) && preg_match_all('/(?<!\d)\d{10}(?!\d)/', (string) $value, $numbers) > 0) {
                    foreach ($numbers[0] as $number) {
                        if ((int) $number >= $base && (int) $number < $base + self::RANGE) {
                            return $column . ' names ' . $number . ', of this run\'s id range';
                        }
                    }
                }
            }
        }

        return ShopChanges::namesRun($row);
    }

    /**
     * A WHERE built from column => value or column => list of values.
     *
     * @since  1.14.0
     */
    private static function conditions(DatabaseInterface $db, array $where, string $alias): string
    {
        if ($where === []) {
            return '';
        }

        $parts = [];

        foreach ($where as $column => $value) {
            $name = $alias . $db->quoteName($column);

            if (\is_array($value)) {
                if ($value === []) {
                    throw new \InvalidArgumentException('an empty list addresses no row: ' . $column);
                }

                $parts[] = $name . ' IN (' . implode(', ', array_map(static fn ($v): string => $db->quote((string) $v), $value)) . ')';
            } else {
                $parts[] = $name . ' = ' . $db->quote((string) $value);
            }
        }

        return ' WHERE ' . implode(' AND ', $parts);
    }

    /**
     * The seam's own connection, on the real tables.
     *
     * Opened for one reading and closed by release() after it: a long-lived one would be
     * shared with any process the suite forks, and closed under the run when that one ends.
     *
     * @since  1.14.0
     */
    private static function real(): DatabaseDriver
    {
        if (self::$real === null) {
            $config = Factory::getContainer()->get('config');
            // Watched as every connection of the process's own (DefaultSeal::watched()); it reads the real tables.
            $real = DefaultSeal::watched((new DatabaseFactory())->getDriver((string) $config->get('dbtype', 'mysqli'), [
                'host'     => (string) $config->get('host'),
                'user'     => (string) $config->get('user'),
                'password' => (string) $config->get('password'),
                'database' => (string) $config->get('db'),
                'prefix'   => (string) $config->get('dbprefix'),
            ]));

            if (!$real instanceof DatabaseDriver) {
                throw new \RuntimeException('the seam\'s own connection is no driver of Joomla\'s: ' . $real::class);
            }

            self::$real = $real;
        }

        return self::$real;
    }

    /**
     * Watch this process's statements, so the shop's foreign keys hold in its copies (the header). The monitor attached
     * before, if any, is handed every statement as before.
     *
     * @param DatabaseDriver $db The process's driver.
     *
     * @since  3.0.0
     */
    private static function watch(DatabaseDriver $db): void
    {
        self::$watched = (int) $db->getCount();
        self::$watcher = new class ($db->getMonitor()) implements QueryMonitorInterface {
            /**
             * @param QueryMonitorInterface|null $found The monitor attached before the seam's.
             */
            public function __construct(private readonly ?QueryMonitorInterface $found)
            {
            }

            /**
             * @param string     $sql         The statement, its prefix replaced.
             * @param array|null $boundParams Its bound values.
             */
            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                ProcessSeam::beforeStatement($sql);
                $this->found?->startQuery($sql, $boundParams);
            }

            /**
             * The statement ran.
             */
            public function stopQuery(): void
            {
                $this->found?->stopQuery();
            }
        };
        $db->setMonitor(self::$watcher);
    }

    /**
     * The watch's step before each statement of this process (watch()), for nothing else to call: the copies that
     * refer to a table rows were removed from are swept first, then a statement that removes rows from such a table is
     * noted. When statements ran that the watch did not see (a suite's own monitor stood in its place), every copy that
     * refers to another table is swept.
     *
     * @param string $sql The statement, its prefix replaced.
     *
     * @since  3.0.0
     */
    public static function beforeStatement(string $sql): void
    {
        // The session's copy first, so the seal finds it whichever statement names #__session first (DefaultSeal).
        if (self::$db !== null) {
            DefaultSeal::session(connection: self::$db, sql: $sql);
        }

        self::guard($sql);
        $count = (int) self::$db?->getCount();
        $unseen = $count > self::$watched + 1;
        self::$watched = $count;
        $removes = preg_match('/^\s*(?:DELETE|REPLACE)\b/i', $sql) === 1;
        $named = [];

        foreach (self::$foreignKeys as $keys) {
            foreach ($keys as [$table]) {
                if ($unseen) {
                    self::$removedFrom[$table] = true;
                }

                if ($removes && preg_match('/(?<![\w$])' . preg_quote($table, '/') . '(?![\w$])/', $sql) === 1) {
                    $named[$table] = true;
                }
            }
        }

        if (self::$removedFrom !== []) {
            self::sweep();
        }

        self::$removedFrom = $named;
    }

    /**
     * The seal's step before each statement of this process, for nothing else to call: the seam's watch and, while
     * sealed, a suite's monitor (monitored()) take it. A temporary table the statement makes is this process's own from
     * then on; while sealed, a statement that reaches a table this process neither holds nor made (reaches()) is
     * refused before it runs, and remembered for untouched().
     *
     * @param string $sql The statement, its prefix replaced.
     *
     * @throws \RuntimeException When the seal refuses it.
     *
     * @since  3.0.0
     */
    public static function guard(string $sql): void
    {
        $prefix = (string) self::$db?->getPrefix();

        if (preg_match('/^\s*CREATE\s+TEMPORARY\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_$]+)/i', $sql, $made) === 1) {
            self::$temporary[$made[1]] = true;
        }

        if (!self::$sealed || self::$copying) {
            return;
        }

        $outside = array_values(array_filter(self::reaches(sql: $sql, prefix: $prefix), static fn (string $table): bool => self::$db === null || !DefaultSeal::lets(connection: self::$db, table: $table)));

        if ($outside === []) {
            return;
        }

        $line = 'a statement the seal refused, before it ran: it reaches ' . implode(', ', $outside)
            . ', which this process holds no copy of: ' . mb_substr((string) preg_replace('/\s+/', ' ', trim($sql)), 0, 160);
        self::$refused[] = $line;

        throw new \RuntimeException($line);
    }

    /**
     * Delete the rows of the copies that no longer find the row they refer to in a table rows were removed from, and
     * on down: what ON DELETE CASCADE does in the shop's tables (the header).
     *
     * @since  3.0.0
     */
    private static function sweep(): void
    {
        $db = self::$db;
        $prefix = $db->getPrefix();

        while (self::$removedFrom !== []) {
            $removedFrom = self::$removedFrom;
            self::$removedFrom = [];

            foreach (self::$foreignKeys as $copy => $keys) {
                if (!isset(self::$tables[$copy])) {
                    continue;
                }

                foreach ($keys as [$table, $columns, $referred]) {
                    if (!isset($removedFrom[$table])) {
                        continue;
                    }

                    $on = [];
                    $named = [];

                    foreach ($columns as $i => $column) {
                        $on[] = 'r.' . $db->quoteName($referred[$i]) . ' = c.' . $db->quoteName($column);
                        $named[] = 'c.' . $db->quoteName($column) . ' IS NOT NULL';
                    }

                    $gone = self::raw(
                        'DELETE c FROM ' . $db->quoteName($prefix . $copy) . ' AS c LEFT JOIN ' . $db->quoteName($table) . ' AS r ON ' . implode(' AND ', $on)
                        . ' WHERE r.' . $db->quoteName($referred[0]) . ' IS NULL AND ' . implode(' AND ', $named),
                        $copy,
                    );

                    if ($gone > 0) {
                        self::$removedFrom[$prefix . $copy] = true;
                    }
                }
            }
        }
    }

    /**
     * One statement of the seam's own on the connection that holds the copies, past the driver: the statement the driver
     * holds is the one about to run, and it stays so.
     *
     * @param string $sql  The statement.
     * @param string $copy The copy it changes, for a failure's sentence.
     *
     * @return int The rows it changed.
     *
     * @since  3.0.0
     */
    private static function raw(string $sql, string $copy): int
    {
        $connection = self::$db->getConnection();
        $failed = 'the seam could not delete the rows of the copy of ' . $copy . ' whose row was removed (server error ';

        try {
            if ($connection instanceof \mysqli) {
                if ($connection->query($sql) === false) {
                    throw new \RuntimeException($failed . $connection->errno . ')');
                }

                return (int) $connection->affected_rows;
            }

            if ($connection instanceof \PDO) {
                return (int) $connection->exec($sql);
            }
        } catch (\mysqli_sql_exception | \PDOException $e) {
            throw new \RuntimeException($failed . $e->getCode() . ')');
        }

        throw new \LogicException('the seam keeps the shop\'s foreign keys over a mysqli or PDO connection only');
    }

    /**
     * The shop's foreign keys of a table, as its copy keeps them (the header): each as the table referred to (with the
     * prefix), the table's columns and that table's columns, in order. A key whose ON DELETE is not CASCADE is refused.
     *
     * @param string $table The table, without the prefix.
     *
     * @return list<array{0: string, 1: list<string>, 2: list<string>}>
     *
     * @since  3.0.0
     */
    private static function foreignKeysOf(string $table): array
    {
        $real = self::real();
        $keys = [];

        foreach ($real->setQuery(
            'SELECT k.CONSTRAINT_NAME AS name, k.COLUMN_NAME AS col, k.REFERENCED_TABLE_NAME AS referred, k.REFERENCED_COLUMN_NAME AS referredCol, r.DELETE_RULE AS onDelete'
            . ' FROM information_schema.KEY_COLUMN_USAGE AS k INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS AS r'
            . ' ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.TABLE_NAME = k.TABLE_NAME AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME'
            . ' WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ' . $real->quote($real->getPrefix() . $table)
            . ' AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION',
        )->loadObjectList() ?: [] as $row) {
            if ((string) $row->onDelete !== 'CASCADE') {
                throw new \LogicException('the copy of ' . $table . ' cannot keep the shop\'s foreign key ' . $row->name . ': its ON DELETE is ' . $row->onDelete . ', and the seam carries CASCADE only');
            }

            $keys[(string) $row->name][0] = (string) $row->referred;
            $keys[(string) $row->name][1][] = (string) $row->col;
            $keys[(string) $row->name][2][] = (string) $row->referredCol;
        }

        return array_values($keys);
    }

    /**
     * Close the seam's own connection once a reading is done.
     *
     * @since  1.14.0
     */
    private static function release(): void
    {
        if (self::$real !== null) {
            self::$real->disconnect();
            self::$real = null;
        }
    }

    /**
     * The marker table, which exists only where the copies are.
     *
     * @since  1.14.0
     */
    private static function marker(): string
    {
        return self::$db->quoteName('#__alfa_process_seam');
    }

    /**
     * The table name without its prefix, and nothing else.
     *
     * @since  1.14.0
     */
    private static function name(string $table): string
    {
        $table = preg_replace('/^#__/', '', $table);

        if (!preg_match('/^[a-z0-9_]+$/', $table)) {
            throw new \InvalidArgumentException('not a table name: ' . $table);
        }

        return $table;
    }

    /**
     * Refuse while a transaction is open: making a copy must never commit it.
     *
     * @since  1.14.0
     */
    private static function refuseInTransaction(): void
    {
        if ((int) self::$db->setQuery('SELECT @@in_transaction')->loadResult() !== 0) {
            throw new \LogicException('the seam is engaged outside a transaction only');
        }
    }

    /**
     * Refuse to go on when the connection that holds the copies is gone.
     *
     * @since  1.14.0
     */
    private static function assertConnection(): void
    {
        if (self::$db === null || self::$db->getConnection() !== self::$connection) {
            throw new \RuntimeException('the connection that holds this process\'s copies is gone: nothing more is run');
        }
    }

    /**
     * Hand the seam down to the processes this one starts.
     *
     * @since  1.14.0
     */
    private static function export(): void
    {
        putenv(self::ENV . '=' . json_encode(['base' => self::$base, 'writes' => self::$writes, 'log' => self::$logFolder]));

        // A stop probe watching this process from outside learns when a change is in force.
        if (getenv('ALFA_SEAM_TRACE') === '1') {
            $last = end(self::$writes);
            fwrite(STDERR, '[seam] ' . getmypid() . ' ' . ($last[0] ?? 'none') . ' ' . ($last[1] ?? '') . "\n");
        }
    }
}

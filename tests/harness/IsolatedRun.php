<?php

/**
 * TEST ONLY: a suite's run kept apart from the site it runs on, on tables of its own.
 *
 * On a site whose database is MySQL (an installed copy, under administrator/components/com_alfa), the run uses the
 * site's own database server, connected as Joomla connects the site, under a table prefix of its own: the suite's word,
 * six letters and digits of the run's own, and _. The tables it makes are dropped when it ends, however it ends, and the
 * tables a stopped run of the same suite left are dropped first. No table of the shop is read or written and no stock
 * moves. In this repository no site's database is reached: SQLite in memory, with the statements of MySQL the component
 * speaks said in SQLite's words (IsolatedSqlite). Either way the component's own tables are made from its install SQL
 * (componentTables()), and the run's log lines go to a folder of its own, removed when it ends. On a site, every other
 * table of the site is the run's own empty copy of it (siteTables()).
 *
 * THE SHOP'S TABLES IN THE RUN. On a site, a run whose processes work together (one holds an order's lock while another
 * queues behind it, a worker the suite talks to) holds every table its orders reach under its prefix, with the shop's
 * definition and keys (heldOrders()). Only the configuration the product reads comes with the shop's rows
 * (CONFIGURATION: the currencies, the form's fields, the languages, the plugins, the statuses, the taxes, the
 * discounts, the groups and their permissions, the document types, the places, the catalogue), the settings of the
 * payment and shipping plugins blank (ProcessSeam::BLANKED, the one list of it, which the seam's copies take blank too). Every table that holds people's or orders' data is laid empty (PEOPLE:
 * the accounts, the addresses, the orders, the carts, the documents, the credit, the payment references, the methods'
 * logs, the stock's ledgers of orders' lines, the action log), and so are the shop's payment and shipping methods with
 * their scopes, whose settings hold its gateways' keys (a run's arms use methods of their own), and every other table
 * of the component (among them the API keys and the outbound feed's listeners, which hold keys): the run makes its own
 * rows there. A table's foreign keys point at the run's tables, and the tables they point at come too, with the shop's
 * rows only when they are configuration.
 *
 * ITS NUMBERS. Every table a run lays that numbers its own rows starts at a range of the run's (base()), as the seam's
 * copies do, by the one rule of it (ProcessSeam::range()): no row a run makes has a number the shop gives. Before it, a
 * run went on from the shop's next number, so the run's first user had the number of the shop's next visitor, and a row
 * of the shop's that named the visitor was told as the run's (ProcessSeam::attribution()). A row laid with the shop's
 * keeps its number, and so does one a suite inserts with a number of its own. A table whose number column is too small
 * for the range (NARROW) is never widened, the run's tables being the shop's own: it goes on from the shop's next
 * number, and its rows are told from the shop's by something else than their number. In memory the same holds for the
 * component's tables (componentTables()). A table a suite makes itself is numbered as the suite makes it.
 *
 * A RUN THAT STOPPED. start() drops every table an earlier run of the same word left (a run killed before its end) and
 * names them (swept), never a table of the shop's.
 *
 * ITS PROCESSES. Every process the run starts inherits it (ENV). A worker adopts it after Joomla's framework.php, before
 * anything reads the database (adopt()), and states the prefix it is on with its ready line (adoption()); SuiteWorker
 * refuses a worker that booted on the shop's tables (adopted()), so nothing it would run reaches them.
 *
 * ITS RUNNER. The runner's slots come with the shop's rows and the gates shut (ProcessSeam::shutGates()): no request of
 * the run ticks the runner after its answer, which would run the run's work, a delivery to a receiver of the run's
 * among it, beside the suite's arms. A suite runs its work itself, by its batch or by its job.
 *
 * ITS FILES. The files a run's media code and its downloads write, list and delete are under folders of its own, never
 * the shop's: the run's settings of the component name its upload folder (media_save_location: uploadFolder()) and its
 * download store (downloads_storage_path: downloadStore()), tmp/<the run's prefix>media and tmp/<the run's
 * prefix>downloads under the site's root on a site, the run's word and six hex digits for the prefix in memory; made
 * when the run starts and removed with their files at its end, an earlier run's of the word swept as its tables are.
 * The store's deny-all guard files land in the run's store. It is one rule, kept wherever the run's settings of the
 * component are made: on a site wherever the run's extensions are laid (ownFolders()), laid with the shop's rows the
 * component's row taking the folders in its settings, laid empty the component's own row laid alone, its settings the
 * folders and nothing else; and wherever a suite of the run sets Joomla's components in memory (components(), the only
 * way a suite of a run does it), whose component's settings take the folders beside the suite's own. A suite that runs
 * from a shop's root, as the runner runs every suite, has that shop's images and download store under its root, so
 * neither is ever one a run works in. The run's pictures (alfa_media) are laid empty, so a clean of
 * the files no row names, which walks the upload folder alone, walks the run's, and never takes a file of the shop's
 * for one no row names.
 *
 * ITS CACHE AND ITS LOG. Every process of a run keeps its cache in a folder of its own and caching off
 * (ProcessSeam::ownCache(), the seam's one way of it), so nothing the run reads from its tables is stored where the shop
 * reads, and writes its log lines in the run's log folder (log_path), never in the site's: a line, deferred ones among
 * them, names the run's rows.
 *
 * ITS MAIL. No process of a run reaches the mailer, whatever its fixtures look like: start() and adopt() engage MailOff
 * (harness/MailOff.php), whose stand-in refuses every message as Joomla does with mail off, and every refusal of every
 * process of the run is kept in the run's log folder, read with MailOff::refused().
 *
 * THE GUARD. In every process of a run on a site, a statement that names a table outside the run's prefix is refused
 * before it runs, and counted for the whole run (refused()). The run's driver says every statement through guard(), so
 * no monitor a suite sets takes its place. Only the run's own statements that lay its tables from the shop's, and drop
 * the tables a stopped run left, name them.
 *
 * Required by a suite after Joomla's bootstrap.php and the component's namespaces, before anything reads Joomla's
 * configuration; it defines JDEBUG (off), which Joomla's framework.php would define from the site's configuration:
 *
 *   require \dirname(__DIR__) . '/harness/IsolatedRun.php';
 *   $run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zvalue', settings: $settings);
 *   $db = $run->db;
 *   $run->componentTables(installSql: $installSql, tables: ['alfa_item_fields', 'alfa_item_field_values']);
 *   $db->setQuery('CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `lang_code` VARCHAR(7))' . $run->options)->execute();
 *   $run->siteTables();   // every other table of the site, empty, for what Joomla's own code reads
 *
 * A run of processes that work together, from a suite booted on Joomla's framework.php, before anything reads the
 * database, and its workers:
 *
 *   $run = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zkwm', settings: []);
 *   $run->heldOrders();         // every table an order reaches: the configuration with the shop's rows, the rest empty
 *   $run->siteTables();         // Joomla's other tables, empty
 *   ...
 *   IsolatedRun::refused();     // [] when no process of the run named a table outside its prefix
 *
 *   IsolatedRun::adopt();       // in the worker, after framework.php; its ready line: 'isolated' => IsolatedRun::adoption()
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or die;

// Joomla's own framework.php defines JDEBUG from the site's configuration; a run reaches Joomla through bootstrap.php
// alone, which does not, and Joomla's database service reads it when it connects to MySQL. A run's debug is off.
\defined('JDEBUG') || \define('JDEBUG', false);

require_once __DIR__ . '/Components.php';
require_once __DIR__ . '/MailOff.php';
require_once __DIR__ . '/ProcessSeam.php';
require_once __DIR__ . '/ProcessEnd.php';
require_once __DIR__ . '/OwnFolders.php';

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Mysql\MysqlDriver;
use Joomla\Database\Mysqli\MysqliDriver;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\DI\Container;
use Joomla\DI\ContainerResource;
use Joomla\Event\DispatcherInterface;

final class IsolatedRun
{
    /** The environment entry every process of a run inherits: its prefix, the site's, and its log folder. */
    public const ENV = 'ALFA_ISOLATED_RUN';

    /**
     * What a run lays with the shop's rows: the configuration the product reads, by table, with why. A name ending in _
     * stands for every table it begins; any other name for itself and every table named after it (its names per
     * language, its scopes). A table PEOPLE names is laid empty all the same.
     *
     * @var array<string, string>
     */
    public const CONFIGURATION = [
        'alfa_currencies' => 'the currencies an order and its amounts are in',
        'alfa_form_fields' => 'the checkout form\'s fields, their names per language and who sees them',
        'alfa_form_field_groups' => 'the groups the form\'s fields are shown in',
        'languages' => 'the content languages, which name the tables kept per language',
        'extensions' => 'the installed and enabled plugins and their settings, the component\'s options among them (the payment and shipping plugins\' settings blank: ProcessSeam::BLANKED)',
        'alfa_orders_statuses' => 'the order statuses, their names per language and what each one does',
        'alfa_orderstatus_recipients' => 'the administrators a status e-mails, by their user ids',
        'assets' => 'what each group may do, which every permission check reads',
        'usergroups' => 'the users\' groups, which every permission check reads',
        'viewlevels' => 'the access levels, the groups each one admits',
        'template_styles' => 'the site\'s and the administrator\'s template styles, the default ones a page is rendered with',
        'alfa_usergroups' => 'the component\'s settings of each group: how its prices are shown',
        'alfa_document_types' => 'the document types an order\'s documents are issued as',
        'alfa_document_series' => 'the numbering series of the document types',
        'alfa_places' => 'the countries and regions, their names and their order per language',
        'alfa_items' => 'the products, their names, categories, prices and price index',
        'alfa_item_' => 'the products\' fields, variants, sections and downloads',
        'alfa_categories' => 'the categories, their names and who sees them',
        'alfa_manufacturers' => 'the manufacturers',
        'alfa_labels' => 'the products\' labels',
        // Not alfa_media, the products' pictures: the run lays it empty. No arm of a run reads the shop's, and a delete
        // in the run of a product whose pictures were the shop's would remove the shop's files with their rows
        // (media_full_deletion).
        'alfa_page_sections' => 'the sections a product\'s page shows',
        'alfa_page_section_' => 'the categories a page section is shown or not shown in',
        'alfa_search_' => 'the product search\'s words and rebuilds',
        'alfa_inventory_stock' => 'the stock of each product at each location',
        'alfa_inventory_locations' => 'the stock\'s locations',
        'alfa_skus' => 'the products\' stock keeping units',
        'alfa_taxes' => 'the taxes an order\'s lines, shipping and fees are charged',
        'alfa_tax_' => 'a tax\'s scopes: the products, categories, manufacturers, places and groups it applies to',
        'alfa_discounts' => 'the discounts the prices are given',
        'alfa_discount_' => 'a discount\'s scopes',
        'alfa_price_contexts' => 'the price contexts the price index is kept for',
        'alfa_price_group_sets' => 'the sets of groups the price contexts are kept for',
        'alfa_cart_rules' => 'the cart rules and coupons, and who they are for',
        'alfa_cart_rule_' => 'a cart rule\'s groups and conditions',
        'alfa_work_declarations' => 'the work the component and its plugins declare to the runner',
        'alfa_meta' => 'the runner\'s own facts',
        'alfa_task_slots' => 'the runner\'s slots and gates',
    ];

    /**
     * What a run lays empty though CONFIGURATION names it, by table (a name ending in _ for every table it begins, one in
     * slashes a pattern), with why: every table that holds people's or orders' data, and the shop's payment and shipping
     * methods with their scopes, whose settings hold its gateways' keys. The run makes its own rows there.
     *
     * @var array<string, string>
     */
    public const PEOPLE = [
        'users' => 'people\'s accounts: their names, e-mails and password hashes',
        'user_usergroup_map' => 'which person is in which group',
        'alfa_user_info' => 'the customers\' names, addresses and telephone numbers',
        'alfa_users' => 'the shop\'s notes on its customers',
        'alfa_orders' => 'the orders: who bought what and where it goes',
        'alfa_order_' => 'every table of an order: its lines, payments, shipments, disputes and activity',
        'alfa_cart' => 'the carts',
        'alfa_cart_items' => 'the carts\' lines',
        'alfa_cart_item_fields' => 'what a cart\'s lines were given',
        'alfa_cart_coupons' => 'the coupons a cart holds',
        'alfa_documents' => 'the documents issued for orders',
        'alfa_document_items' => 'the documents\' lines',
        'alfa_document_taxes' => 'the documents\' taxes',
        'alfa_customer_credit_' => 'the customers\' credit accounts and transactions',
        'alfa_payment_references' => 'the payments\' references at their providers',
        'alfa_refund_report_outcomes' => 'the outcomes of the providers\' refund reports',
        'alfa_action_once' => 'the actions done once for an order or a payment',
        '/^alfa_(payments|shipments)_[a-z0-9_]+_logs$/' => 'what a payment or shipping method logged about its payments',
        '/^alfa_(payments|shipments)(_[a-z]{2,3}_[a-z]{2,3})?$/' => 'the shop\'s payment and shipping methods and their names per language: their settings hold its gateways\' keys, and a run\'s arms use methods of their own (OwnMethods)',
        'alfa_payment_' => 'a payment method\'s scopes, fee taxes and the shipping methods it goes with, which follow the methods',
        'alfa_shipment_' => 'a shipping method\'s scopes and taxes, which follow the methods',
        'alfa_items_shipments' => 'the shipping methods each product is sent with, which follow the methods',
        'alfa_items_payments' => 'the payment methods each product is paid with, which follow the methods',
        'alfa_inventory_reservations' => 'the stock held for orders\' lines',
        'alfa_inventory_movements' => 'the stock\'s ledger: what each order, document and person moved',
        'alfa_inventory_operations' => 'the stock commands each order and document gave',
        'alfa_inventory_line_provenance' => 'what stock each order line was placed on',
        'alfa_inventory_line_resolutions' => 'how staff resolved an order line\'s stock',
        'alfa_inventory_integrity_holds' => 'the stock held back after an order line\'s command',
        'action_logs' => 'what people did on the site, by name and address',
    ];

    /** The file in the run's log folder that keeps every message refused in any process of the run (MailOff). */
    public const MAIL = 'mail';

    /** A table of a run, by its prefix: the run's word, six hex digits, _. */
    private const RUN_TABLE = '/^z[a-z]{2,10}[0-9a-f]{6}_/';

    /** The types of a number column that cannot hold the range's numbers (ITS NUMBERS). */
    private const NARROW = ['tinyint', 'smallint', 'mediumint'];

    /** @var array{prefix: string, site: string, log: string, base: int}|null The run this process is on, or none. */
    private static ?array $run = null;

    /** @var int The first id of the run's range, on a site and in memory; 0 when no run is on. */
    private static int $base = 0;

    /** @var string|null The prefix the run's folders are named by (folderOf()); null when no run is on. */
    private static ?string $folders = null;

    /** @var array<string, true> Every table outside the run's prefix, by its name in lowercase: a statement naming one is refused. */
    private static array $outside = [];

    /** True while the run itself names tables outside its prefix: laying its own from the shop's, dropping a stopped run's. */
    private static bool $own = false;

    /** The run's own driver on a site, which the default seal watches as every connection (DefaultSeal::watched()). */
    private static ?DatabaseDriver $driver = null;

    /**
     * What a run in memory needs of SQLite, by the version that brought it: the words IsolatedSqlite says MySQL's own
     * by. SHOW COLUMNS is said by pragma_table_info(), from 3.16.0 on, and the product's ON DUPLICATE KEY UPDATE by
     * ON CONFLICT ... DO UPDATE (UPSERT), from 3.24.0 on.
     *
     * @var array<string, string>
     */
    public const SQLITE_NEEDS = [
        '3.16.0' => "pragma_table_info(), which the run says MySQL's SHOW COLUMNS by",
        '3.24.0' => "UPSERT (ON CONFLICT ... DO UPDATE), which the run says the product's ON DUPLICATE KEY UPDATE by",
    ];

    /**
     * What a run in memory needs that an SQLite of the version given lacks (SQLITE_NEEDS), one line each: none when it
     * lacks nothing.
     *
     * @param  string  $version  The SQLite's version (sqlite_version()).
     *
     * @return list<string>
     */
    public static function sqliteLacks(string $version): array
    {
        $lacks = [];

        foreach (self::SQLITE_NEEDS as $since => $feature) {
            if (version_compare($version, $since, '<')) {
                $lacks[] = $feature . ' (SQLite ' . $since . ')';
            }
        }

        return $lacks;
    }

    /**
     * @param  bool               $onSite      Whether the run is on the site's own database server.
     * @param  DatabaseInterface  $db          The run's database, Joomla's own for the run.
     * @param  string             $options     The table options of a table the suite makes itself: MySQL's InnoDB in
     *                                         utf8mb4, as Joomla makes its own, or none on SQLite.
     * @param  string             $sitePrefix  The site's own table prefix, on a site; '' on SQLite.
     * @param  list<string>       $swept       The tables an earlier run of the same word left, dropped at its start.
     */
    private function __construct(
        public readonly bool $onSite,
        public readonly DatabaseInterface $db,
        public readonly string $options,
        private readonly string $sitePrefix = '',
        public readonly array $swept = [],
    ) {
    }

    /**
     * The run's configuration and database, before anything reads them: the site's configuration (on a site) or one
     * for SQLite in memory, the suite's settings over it, the run's log folder as Joomla's log path, and the database.
     * A run the machine cannot start (no pdo_sqlite, an older SQLite, no site's MySQL, a database that does not answer)
     * ends with 2, the suite skipped for its environment; a word of the wrong form, or folders the run cannot make, fail
     * the suite (exit 1); each says why.
     *
     * @param  string                $docroot    The Joomla docroot the suite runs on.
     * @param  bool                  $installed  Whether the suite is the installed copy's (no administrator/src beside it).
     * @param  string                $word       The suite's own word, z and lowercase letters, that starts its tables' prefix.
     * @param  array<string, mixed>  $settings   The configuration values the suite sets over the site's.
     */
    public static function start(string $docroot, bool $installed, string $word, array $settings): self
    {
        if (preg_match('/^z[a-z]{2,10}$/', $word) !== 1) {
            self::fail("The run's word {$word} is not z and two to ten lowercase letters.");
        }

        $siteConfig = $docroot . '/configuration.php';
        $onSite = $installed && is_file($siteConfig)
            && preg_match('/\\$dbtype\\s*=\\s*[\'"](mysqli|mysql|pdomysql)[\'"]/i', (string) file_get_contents($siteConfig)) === 1;

        if ($onSite) {
            require_once $siteConfig;
        } else {
            if (!class_exists(\PDO::class) || !\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
                self::lacks("PHP's pdo_sqlite is needed: the run's tables are made on SQLite in memory.");
            }

            $version = (string) (new \PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn();
            $lacks = self::sqliteLacks(version: $version);

            if ($lacks !== []) {
                self::lacks('This PHP\'s SQLite ' . $version . ' lacks ' . implode(' and ', $lacks) . '.');
            }

            // No site's database is reached: the configuration names SQLite in memory, and the run's database is made below.
            class_alias((new class () {
                public $dbtype = 'sqlite';
                public $host = '';
                public $user = '';
                public $password = '';
                public $db = ':memory:';
                public $dbprefix = 'x_';
            })::class, 'JConfig');
        }

        $container = Factory::getContainer();
        // The default seal's record watches the site's driver before the run takes the prefix of its own (DefaultSeal).
        DefaultSeal::begin();

        // On a site, the component's classes reachable before the run's own work names them (the runner's gates when its
        // slots are laid): a suite starts its run before its application, which would make them reachable later. A run
        // in memory has no site whose extensions Joomla could map; its suite reaches the classes as it does.
        if ($onSite) {
            ProcessSeam::extensionClasses();
        }
        $config = $container->get('config');
        // Joomla asked for its configuration before there is an application (a word translated) reads the site's file
        // itself, past the container: it is given the run's, on a site with the run's settings over the site's, and in
        // memory for no second JConfig beside the run's.
        Factory::$config = $config;
        $log = self::logFolder($word);

        foreach (['log_path' => $log] + $settings as $name => $value) {
            $config->set($name, $value);
        }

        // Caching off and the run's cache in a folder of its own, as the seam keeps a process's.
        ProcessSeam::ownCache();
        self::$base = ProcessSeam::range();

        // No process of the run reaches the mailer: every message is refused and kept in the run's log folder.
        MailOff::engage(record: $log . '/' . self::MAIL);

        return $onSite ? self::onSite($container, $word) : self::inMemory($container, $word);
    }

    /**
     * The component's own tables, from its install SQL: the ones named, or every one it makes. On MySQL its own
     * statements, split as Joomla's installer splits the file, comments left out, each named constraint (a foreign key)
     * named with the run's prefix: InnoDB keeps a constraint's name once per database, so a table keeping the name of
     * the shop's own beside it is refused (errno 121). The keys are kept, with what they do on a delete. On SQLite in SQLite's words: no keys,
     * comments, character sets or engine options, a column that numbers itself an INTEGER PRIMARY KEY, an enum a TEXT,
     * MySQL's current_timestamp() SQLite's CURRENT_TIMESTAMP, and a column MySQL computes (GENERATED ALWAYS AS) a plain
     * column, which SQLite leaves empty: a suite that reads one runs on MySQL. A table named that the install SQL does
     * not make, or none made at all, fails the suite (exit 1).
     *
     * @param  string             $installSql  The component's install.mysql.utf8.sql.
     * @param  list<string>|null  $tables      The tables, without the prefix (alfa_items, alfa_item_fields); null for
     *                                         every table the install SQL makes.
     */
    public function componentTables(string $installSql, ?array $tables = null): void
    {
        $sql = (string) file_get_contents($installSql);
        preg_match_all('/CREATE TABLE IF NOT EXISTS `#__([a-z0-9_]+)` \((.*?)\n\)[^;]*;/s', $sql, $found, PREG_SET_ORDER);
        $unknown = array_diff($tables ?? [], array_column($found, 1));

        if ($unknown !== []) {
            self::fail('Not in the install SQL: ' . implode(', ', $unknown));
        }

        $wanted = static fn (string $table): bool => $tables === null || \in_array($table, $tables, true);
        $made = [];

        foreach ($this->onSite ? DatabaseDriver::splitSql($sql) : [] as $statement) {
            if (preg_match('/^CREATE TABLE IF NOT EXISTS `#__([a-z0-9_]+)`/', trim($statement), $named) === 1 && $wanted($named[1])) {
                $this->db->setQuery(self::ownConstraints(statement: rtrim(trim($statement), ';'), prefix: $this->db->getPrefix()))->execute();
                $made[] = $named[1];
            }
        }

        foreach ($this->onSite ? [] : $found as [, $table, $body]) {
            if (!$wanted($table)) {
                continue;
            }

            $columns = [];
            // A column that numbers itself is SQLite's INTEGER PRIMARY KEY AUTOINCREMENT, which goes on from the number
            // kept for its table (ownNumbers()); its PRIMARY KEY line then goes.
            $numbered = preg_match('/^\s*`(\w+)`[^\n]*AUTO_INCREMENT/m', $body, $own) === 1 ? $own[1] : null;

            foreach (explode("\n", $body) as $line) {
                $line = trim($line);

                // A key, and the lines a foreign key goes on with.
                if ($line === '' || str_starts_with($line, '--') || preg_match('/^((UNIQUE |FULLTEXT |SPATIAL )?(KEY|INDEX|CONSTRAINT|FOREIGN KEY)|REFERENCES|ON (DELETE|UPDATE))\b/', $line) === 1
                    || ($numbered !== null && str_starts_with($line, 'PRIMARY KEY'))) {
                    continue;
                }

                if ($numbered !== null && str_starts_with($line, '`' . $numbered . '`')) {
                    $columns[] = '`' . $numbered . '` INTEGER PRIMARY KEY AUTOINCREMENT';

                    continue;
                }

                $line = (string) preg_replace(["/\\s+COMMENT\\s+'(?:[^']|'')*'/", '/\b(UNSIGNED|AUTO_INCREMENT)\b/i', "/\\benum\\((?:[^)']|'(?:[^']|'')*')*\\)/i",
                    '/\s+(CHARACTER SET|COLLATE)\s+\w+/i', '/\s+ON UPDATE\s+\w+(\(\d*\))?/i', "/DEFAULT \\(('(?:[^']|'')*')\\)/",
                    '/\bDEFAULT current_timestamp\(\d*\)/i', '/\s+GENERATED ALWAYS AS \(.*\)\s+(STORED|VIRTUAL)\b/i'],
                    ['', '', 'TEXT', '', '', 'DEFAULT $1', 'DEFAULT CURRENT_TIMESTAMP', ''], $line);
                $columns[] = rtrim($line, ',');
            }

            $this->db->setQuery('CREATE TABLE `#__' . $table . '` (' . implode(', ', $columns) . ')')->execute();
            $made[] = $table;
        }

        if ($made === []) {
            self::fail('The install SQL ' . $installSql . ' makes no table.');
        }

        $this->ownNumbers($made);
    }

    /**
     * The tables given number their next row from the run's range (ITS NUMBERS): the first one base() + 1. A table that
     * numbers no row of its own is passed over, and on MySQL one whose number column is too small (NARROW).
     *
     * @param  list<string>  $tables  The run's tables, just laid, without the prefix.
     */
    private function ownNumbers(array $tables): void
    {
        $db = $this->db;
        $prefix = $db->getPrefix();
        $laid = array_flip(array_map(static fn (string $table): string => $prefix . $table, $tables));

        if (!$this->onSite) {
            foreach ($db->setQuery("SELECT name FROM sqlite_master WHERE type = 'table' AND sql LIKE '% PRIMARY KEY AUTOINCREMENT%'")->loadColumn() ?: [] as $table) {
                if (isset($laid[$table])) {
                    $db->setQuery('INSERT INTO sqlite_sequence (name, seq) VALUES (' . $db->quote((string) $table) . ', ' . self::$base . ')')->execute();
                }
            }

            return;
        }

        foreach ($db->setQuery(
            'SELECT TABLE_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ' . $db->quote(str_replace('_', '\\_', $prefix) . '%')
            . " AND EXTRA LIKE '%auto_increment%'",
        )->loadRowList() ?: [] as [$table, $type]) {
            if (isset($laid[$table]) && !\in_array(strtolower((string) $type), self::NARROW, true)) {
                $db->setQuery('ALTER TABLE ' . $db->quoteName((string) $table) . ' AUTO_INCREMENT = ' . (self::$base + 1))->execute();
            }
        }
    }

    /**
     * A CREATE TABLE statement with each named constraint named with the run's prefix (#__, which the database
     * replaces), as its tables are. A name that would pass MySQL's 64 characters fails the suite (exit 1).
     *
     * @param  string  $statement  The statement, as the install SQL writes it.
     * @param  string  $prefix     The run's table prefix.
     */
    public static function ownConstraints(string $statement, string $prefix): string
    {
        return (string) preg_replace_callback('/\bCONSTRAINT\s+`(\w+)`/i', static function (array $named) use ($prefix): string {
            if (\strlen($prefix . $named[1]) > 64) {
                self::fail("The constraint {$named[1]} under the run's prefix {$prefix} passes MySQL's 64 characters.");
            }

            return 'CONSTRAINT `#__' . $named[1] . '`';
        }, $statement);
    }

    /**
     * Every table of Joomla and of the other extensions of the site that the run has not made, made for the run empty,
     * with the site's own definition (its columns and keys; MySQL copies no foreign key): whatever their code reads
     * during the run, it reads none of the shop's rows, and what it writes stays in the run, dropped with it. The
     * component's own tables are the suite's to make (componentTables(), or its own), never copied: a suite decides
     * which of them a run has. Called once, after the suite made its own tables, which keep their own definitions. On
     * SQLite in memory there is no site: nothing is made, and a table the suite does not make is not there.
     *
     * One table comes with the shop's rows, as CONFIGURATION says it: the template styles (shopTables()), the default
     * styles a page or a layout is drawn with (harness SiteTemplate), which no arm writes. A run that lays them empty
     * has no style to draw with (build 87: four runs with no administrator default). A suite that made its own keeps
     * them.
     */
    public function siteTables(): void
    {
        if (!$this->onSite) {
            return;
        }

        $this->shopTables(['template_styles']);

        $prefix = $this->db->getPrefix();
        $tables = $this->db->setQuery("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->loadColumn() ?: [];
        $made = [];

        self::own(function () use ($tables, $prefix, &$made): void {
            foreach ($tables as $table) {
                $name = substr((string) $table, \strlen($this->sitePrefix));

                if (!str_starts_with((string) $table, $this->sitePrefix) || preg_match(self::RUN_TABLE, (string) $table) === 1
                    || str_starts_with($name, 'alfa_') || \in_array($prefix . $name, $tables, true)) {
                    continue;
                }

                $this->db->setQuery('CREATE TABLE ' . $this->db->quoteName($prefix . $name) . ' LIKE ' . $this->db->quoteName((string) $table))->execute();
                $made[] = $name;
            }
        });

        $this->ownNumbers($made);
        $this->ownFolders();
    }

    /**
     * The run's settings of the component name the run's own upload folder and download store (ITS FILES), once the
     * run's extensions are laid: the component's row there takes them in its settings; with no such row (the extensions
     * laid empty), the component's own row is laid from the shop's, alone, its settings the two folders and nothing else.
     * Nothing before the run's extensions are laid, and nothing in memory, where components() keeps the rule.
     */
    private function ownFolders(): void
    {
        if (!$this->onSite) {
            return;
        }

        $db = $this->db;
        $run = $db->getPrefix();
        $tables = array_flip(array_map('strval', $db->setQuery("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->loadColumn() ?: []));

        if (!isset($tables[$run . 'extensions'], $tables[$this->sitePrefix . 'extensions'])) {
            return;
        }

        $component = "type = 'component' AND element = 'com_alfa'";
        $media = $db->quote((string) self::uploadFolder());
        $store = $db->quote((string) self::downloadStore());
        $site = $this->sitePrefix;

        self::own(static function () use ($db, $run, $site, $component, $media, $store): void {
            // The run's extensions may be a table of the suite's own, with fewer columns than the shop's (a suite that
            // lays its own before siteTables()): the component's row is laid with the columns both have, and none where
            // it has no settings to take (build 87, translation-reads).
            $fields = static fn (string $table): array => array_column(array_filter(
                $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($table))->loadAssocList() ?: [],
                static fn (array $column): bool => stripos((string) $column['Extra'], 'GENERATED') === false,
            ), 'Field');
            $shared = array_values(array_intersect($fields($site . 'extensions'), $fields($run . 'extensions')));

            if (!\in_array('params', $shared, true) || array_diff(['type', 'element'], $shared) !== []) {
                return;
            }

            if ((int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($run . 'extensions') . ' WHERE ' . $component)->loadResult() === 0) {
                $columns = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $shared));
                $db->setQuery('INSERT INTO ' . $db->quoteName($run . 'extensions') . ' (' . $columns . ') SELECT ' . $columns . ' FROM ' . $db->quoteName($site . 'extensions') . ' WHERE ' . $component)->execute();
                $db->setQuery('UPDATE ' . $db->quoteName($run . 'extensions') . " SET params = JSON_OBJECT('media_save_location', {$media}, 'downloads_storage_path', {$store}) WHERE {$component}")->execute();

                return;
            }

            $db->setQuery(
                'UPDATE ' . $db->quoteName($run . 'extensions') . " SET params = JSON_SET(IF(JSON_VALID(params), params, '{}'), '$.media_save_location', {$media}, '$.downloads_storage_path', {$store})"
                . " WHERE {$component}",
            )->execute();
        });
    }

    /**
     * Every table an order reaches under the run's prefix, for a run whose processes work together: every table of the
     * component, and Joomla's that CONFIGURATION or PEOPLE names, each with the shop's definition and keys; with the
     * shop's rows only where copied() says so. Called once, before siteTables(), which lays Joomla's other tables.
     *
     * @return list<string> The tables laid, without the prefix.
     */
    public function heldOrders(): array
    {
        $tables = [];

        foreach ($this->db->setQuery("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->loadColumn() ?: [] as $table) {
            $name = substr((string) $table, \strlen($this->sitePrefix));

            if (str_starts_with((string) $table, $this->sitePrefix) && (str_starts_with($name, 'alfa_') || self::copied($name) || self::withheld($name))) {
                $tables[] = $name;
            }
        }

        return $this->shopTables(tables: $tables, empty: array_values(array_filter($tables, static fn (string $name): bool => !self::copied($name))));
    }

    /**
     * Whether a run lays a table with the shop's rows: CONFIGURATION names it and PEOPLE does not.
     *
     * @param  string  $name  The table, without the prefix.
     */
    public static function copied(string $name): bool
    {
        return self::of($name, self::CONFIGURATION, family: true) !== null && !self::withheld($name);
    }

    /**
     * Whether a run withholds the shop's rows of a table (PEOPLE): people's or orders' data, or the shop's methods and
     * their scopes. It lays the table empty and makes its own rows there.
     *
     * @param  string  $name  The table, without the prefix.
     */
    public static function withheld(string $name): bool
    {
        return self::of($name, self::PEOPLE, family: false) !== null;
    }

    /**
     * The entry of a list that names a table: a name ending in _ every table it begins, one in slashes a pattern, any
     * other name the table itself, and with $family every table named after it too.
     *
     * @param  string                 $name    The table, without the prefix.
     * @param  array<string, string>  $list    The list.
     * @param  bool                   $family  Whether a name stands for the tables named after it.
     */
    private static function of(string $name, array $list, bool $family): ?string
    {
        foreach (array_keys($list) as $entry) {
            $named = match (true) {
                str_starts_with($entry, '/') => preg_match($entry, $name) === 1,
                str_ends_with($entry, '_') => str_starts_with($name, $entry),
                default => $name === $entry || ($family && str_starts_with($name, $entry . '_')),
            };

            if ($named) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Tables of the shop under the run's prefix, as the shop has them: each with the shop's definition (SHOW CREATE
     * TABLE), its foreign keys named with the run's prefix (ownConstraints()) and pointing at the run's tables, which
     * come too (with the shop's rows only when they are configuration: copied()); and with the shop's rows, but a table
     * named among the empty ones, the columns ProcessSeam::BLANKED names blank in the rows it says. A table the site does not have,
     * or the run has already, is passed over.
     *
     * @param  list<string>  $tables  The tables laid with their rows, without the prefix.
     * @param  list<string>  $empty   The tables laid without them, named here or there.
     *
     * @return list<string> The tables laid, without the prefix, sorted.
     */
    public function shopTables(array $tables, array $empty = []): array
    {
        if (!$this->onSite) {
            self::lacks("The shop's tables are laid on a site's MySQL only: run the installed copy.");
        }

        $db = $this->db;
        $run = $db->getPrefix();
        $site = $this->sitePrefix;
        $has = array_flip(array_map('strval', $db->setQuery("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->loadColumn() ?: []));
        $bare = static fn (string $table): string => (string) preg_replace('/^#__/', '', $table);
        $empty = array_flip(array_map($bare, $empty));
        $rows = [];

        foreach (array_unique(array_map($bare, [...$tables, ...array_keys($empty)])) as $table) {
            if (isset($has[$site . $table]) && !isset($has[$run . $table])) {
                $rows[$table] = !isset($empty[$table]);
            }
        }

        // The tables a laid table's foreign keys point at come too, with the shop's rows when they are configuration.
        $references = $db->setQuery('SELECT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()')->loadRowList() ?: [];

        do {
            $more = false;

            foreach ($references as [$child, $parent]) {
                if (!str_starts_with((string) $child, $site) || !str_starts_with((string) $parent, $site)) {
                    continue;
                }

                $child = substr((string) $child, \strlen($site));
                $parent = substr((string) $parent, \strlen($site));

                if (isset($rows[$child]) && !isset($rows[$parent]) && isset($has[$site . $parent]) && !isset($has[$run . $parent])) {
                    $rows[$parent] = !isset($empty[$parent]) && self::copied($parent);
                    $more = true;
                }
            }
        } while ($more);

        self::own(static function () use ($db, $site, $run, $rows): void {
            // A table is laid before the tables it points at may be: the keys are checked from the first row on, not here.
            $db->setQuery('SET @alfa_isolated_checks = @@SESSION.foreign_key_checks')->execute();
            $db->setQuery('SET SESSION foreign_key_checks = 0')->execute();

            try {
                foreach ($rows as $table => $withRows) {
                    $shop = $db->quoteName($site . $table);
                    $db->setQuery(self::laid(statement: (string) ($db->setQuery('SHOW CREATE TABLE ' . $shop)->loadRow()[1] ?? ''), site: $site, run: $run))->execute();

                    if ($withRows) {
                        $columns = array_values(array_map(
                            static fn (array $column): string => (string) $column['Field'],
                            array_filter($db->setQuery('SHOW COLUMNS FROM ' . $shop)->loadAssocList() ?: [], static fn (array $column): bool => stripos((string) $column['Extra'], 'GENERATED') === false),
                        ));
                        $list = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', $columns));
                        $db->setQuery('INSERT INTO ' . $db->quoteName($run . $table) . ' (' . $list . ') SELECT ' . ProcessSeam::selected(table: $table, columns: $columns) . ' FROM ' . $shop)->execute();
                    }

                    // The runner's gates shut in the run's slots, as the seam shuts them in its copies: no request of
                    // the run ticks the runner after its answer.
                    if ($table === 'alfa_task_slots') {
                        ProcessSeam::shutGates(db: $db, table: $run . $table);
                    }

                }
            } finally {
                $db->setQuery('SET SESSION foreign_key_checks = @alfa_isolated_checks')->execute();
            }
        });

        $this->ownFolders();
        $laid = array_map('strval', array_keys($rows));
        sort($laid);
        $this->ownNumbers($laid);

        return $laid;
    }

    /**
     * A table of the shop's, as SHOW CREATE TABLE gives it, made the run's: its name and every table it references
     * under the run's prefix (#__, which the database replaces), each named constraint named with it (ownConstraints()).
     *
     * @param  string  $statement  The shop's CREATE TABLE statement.
     * @param  string  $site       The site's table prefix.
     * @param  string  $run        The run's table prefix.
     */
    public static function laid(string $statement, string $site, string $run): string
    {
        $named = preg_quote($site, '/');
        $statement = (string) preg_replace('/^CREATE TABLE `' . $named . '(\w+)`/', 'CREATE TABLE `#__$1`', trim($statement));
        $statement = (string) preg_replace('/\bREFERENCES `' . $named . '(\w+)`/', 'REFERENCES `#__$1`', $statement);

        return self::ownConstraints(statement: $statement, prefix: $run);
    }

    /**
     * In a process the run started, after Joomla's framework.php and before anything reads the database: the process
     * works on the run's tables, under its guard, its log lines in the run's folder. Does nothing in a process no run
     * started.
     *
     * @throws \RuntimeException When the process boots another site, or its database was read before.
     */
    public static function adopt(): void
    {
        $stated = json_decode((string) getenv(self::ENV), true);

        if (!\is_array($stated) || !isset($stated['prefix'], $stated['site'], $stated['log'], $stated['base'])) {
            return;
        }

        $container = Factory::getContainer();
        $config = $container->get('config');

        if ((string) $config->get('dbprefix') !== (string) $stated['site']) {
            throw new \RuntimeException('IsolatedRun: this process boots a site whose tables are not the run\'s shop');
        }

        $config->set('log_path', (string) $stated['log']);
        ProcessSeam::ownCache();
        MailOff::engage(record: (string) $stated['log'] . '/' . self::MAIL);
        $db = self::driver($container, (string) $stated['prefix']);
        self::$run = ['prefix' => (string) $stated['prefix'], 'site' => (string) $stated['site'], 'log' => (string) $stated['log'], 'base' => (int) $stated['base']];
        self::$base = (int) $stated['base'];
        self::outsideOf($db);
    }

    /**
     * The prefix of the run this process is on, for its ready line: null when it is on none.
     */
    public static function adoption(): ?string
    {
        return self::$run['prefix'] ?? null;
    }

    /**
     * In the suite: a process it started is on the run's prefix, as its ready line states (adoption()). Does nothing
     * when this process is on no run.
     *
     * @param  mixed   $stated   What the process stated, null when it stated nothing.
     * @param  string  $process  The process, as the refusal names it ('the worker RefundStartWorker.php').
     *
     * @throws \RuntimeException When it is not on the run's prefix: it is refused.
     */
    public static function adopted(mixed $stated, string $process): void
    {
        if (self::$run === null || $stated === self::$run['prefix']) {
            return;
        }

        throw new \RuntimeException($process . ' booted on ' . ($stated === null ? 'the shop\'s tables' : 'another run\'s') . ', not on the run\'s: refused, so nothing it runs reaches them');
    }

    /**
     * The first id of the run's range: every row a table of the run numbers is above it (ITS NUMBERS). 0 when no run is
     * on.
     */
    public static function base(): int
    {
        return self::$base;
    }

    /**
     * The shop's own table prefix while this process is on a run, for a census of the shop's tables on a connection of
     * its own (BackgroundTables::census()); null when it is on none.
     */
    public static function site(): ?string
    {
        return self::$run['site'] ?? null;
    }

    /**
     * What the guard refused in every process of the run, one line each (guard()); empty when it refused nothing.
     *
     * @return list<string>
     */
    public static function refused(): array
    {
        $file = self::$run === null ? '' : self::$run['log'] . '/refused';

        return $file !== '' && is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
    }

    /**
     * The guard, before each statement of a process of the run on a site: a statement that names a table outside the
     * run's prefix (outside()) is refused before it runs and written to the run's count (refused()). The run's own
     * statements that lay its tables and drop a stopped run's (own()) are not.
     *
     * @param  string  $sql  The statement, its prefix replaced.
     *
     * @throws \RuntimeException When it is refused.
     */
    public static function guard(string $sql): void
    {
        if (self::$run === null || self::$own) {
            return;
        }

        $named = self::outside(sql: $sql, tables: self::$outside);

        if ($named === []) {
            return;
        }

        $site = strtolower(self::$run['site']);
        $shown = array_map(static fn (string $table): string => str_starts_with($table, $site) ? 'the shop\'s #__' . substr($table, \strlen($site)) : $table, $named);
        $line = 'a statement the isolated run refused before it ran: it names ' . implode(', ', $shown) . ', outside the run\'s prefix: '
            . mb_substr(str_ireplace($named, $shown, (string) preg_replace('/\s+/', ' ', trim($sql))), 0, 200);
        file_put_contents(self::$run['log'] . '/refused', $line . "\n", FILE_APPEND | LOCK_EX);

        throw new \RuntimeException($line);
    }

    /**
     * The tables of a list a statement names: each word of it outside its strings, as written or in backquotes, and
     * each string that is a table's whole name.
     *
     * @param  string                $sql     The statement, its prefix replaced.
     * @param  array<string, mixed>  $tables  The tables, by their names in lowercase.
     *
     * @return list<string> The tables it names, in lowercase, each once.
     */
    public static function outside(string $sql, array $tables): array
    {
        $named = [];
        $words = (string) preg_replace_callback('/\'((?:[^\'\\\\]|\\\\.|\'\')*)\'|"((?:[^"\\\\]|\\\\.|"")*)"/s', static function (array $string) use ($tables, &$named): string {
            $value = strtolower($string[2] ?? $string[1]);

            if (isset($tables[$value])) {
                $named[$value] = true;
            }

            return "''";
        }, $sql);
        preg_match_all('/`((?:[^`]|``)+)`|[A-Za-z0-9_$]+/', $words, $found, PREG_SET_ORDER);

        foreach ($found as $word) {
            $name = strtolower(($word[1] ?? '') !== '' ? $word[1] : $word[0]);

            if (isset($tables[$name])) {
                $named[$name] = true;
            }
        }

        return array_map('strval', array_keys($named));
    }

    /**
     * Whether a statement on a connection is the run's own work on the shop's tables: on the run's driver, while it
     * lays its tables from the shop's (own()). The one rule of what a connection may write asks it
     * (DefaultSeal::lets()): laying reads the shop's tables as an INSERT ... SELECT does.
     *
     * @param  object  $connection  The connection a statement runs on.
     *
     * @return bool
     *
     * @since  3.0.0
     */
    public static function laying(object $connection): bool
    {
        return self::$own && self::$driver !== null && self::$driver === $connection;
    }

    /**
     * Run the run's own work on tables outside its prefix, past the guard.
     *
     * @param  callable  $work  The work.
     */
    private static function own(callable $work): mixed
    {
        self::$own = true;

        try {
            return $work();
        } finally {
            self::$own = false;
        }
    }

    /**
     * Every table of the database outside the run's prefix, read once the run is on its driver: the shop's, and any
     * other run's.
     */
    private static function outsideOf(DatabaseInterface $db): void
    {
        $prefix = strtolower(self::$run['prefix'] ?? '');
        self::$outside = [];

        foreach (self::own(static fn (): array => $db->setQuery('SHOW TABLES')->loadColumn() ?: []) as $table) {
            if (!str_starts_with(strtolower((string) $table), $prefix)) {
                self::$outside[strtolower((string) $table)] = true;
            }
        }
    }

    /**
     * The run's driver on the site's MySQL, as Joomla's own database service connects the site (its type, its
     * connection, its utf8mb4 and its encryption, its events), under the run's prefix and with the guard: Joomla's
     * database from then on, in the container and the factory, and the prefix the configuration names.
     *
     * @param  Container  $container  Joomla's container.
     * @param  string     $prefix     The run's table prefix.
     */
    private static function driver(Container $container, string $prefix): DatabaseDriver
    {
        $config = $container->get('config');
        $config->set('dbprefix', $prefix);
        $type = strtolower((string) $config->get('dbtype', 'mysqli'));
        $type = $type === 'pdomysql' ? 'mysql' : $type;
        $type = $type === 'mysql' && !MysqlDriver::isSupported() ? 'mysqli' : $type;
        $options = [
            'driver' => $type, 'host' => $config->get('host'), 'user' => $config->get('user'), 'password' => $config->get('password'),
            'database' => $config->get('db'), 'prefix' => $prefix, 'select' => true, 'factory' => new DatabaseFactory(),
        ] + ($type === 'mysqli' ? ['utf8mb4' => true] : ['charset' => 'utf8mb4']);

        if ((int) $config->get('dbencryption') !== 0) {
            $options['ssl'] = ['enable' => true, 'verify_server_cert' => (bool) $config->get('dbsslverifyservercert')];

            foreach (['cipher', 'ca', 'key', 'cert'] as $value) {
                $set = trim((string) $config->get('dbssl' . $value, ''));

                if ($set !== '') {
                    $options['ssl'][$value] = $set;
                }
            }
        }

        // Watched by the default seal as every connection to the site's database (DefaultSeal::watched()).
        $db = DefaultSeal::watched(match ($type) {
            'mysqli' => new IsolatedMysqli($options),
            'mysql' => new IsolatedMysql($options),
            default => self::lacks("The site's database is {$type}: a run on a site is on MySQL."),
        });
        self::$driver = $db;
        $db->setDispatcher($container->get(DispatcherInterface::class));
        $resources = new \ReflectionProperty(Container::class, 'resources');
        $resources->setValue($container, [DatabaseInterface::class => new ContainerResource(
            $container,
            $db,
            ContainerResource::SHARE | ContainerResource::PROTECT,
        )] + $resources->getValue($container));

        if (property_exists(Factory::class, 'database')) {
            Factory::$database = $db;
        }

        return $db;
    }

    /**
     * The order tables are dropped in so the server refuses none: a table before every table it references, a child
     * before its parent, whatever the order of the names. A table that references itself is no reason to wait.
     *
     * @param  list<string>                $tables      The tables to drop.
     * @param  list<array{0: string, 1: string}>  $references  Each foreign key, as [the table, the table it references].
     *
     * @return list<string> The tables, in the order to drop them; tables that reference each other in a ring, which no
     *                      install SQL makes, last, in their own order.
     */
    public static function dropOrder(array $tables, array $references): array
    {
        $left = array_values(array_unique($tables));
        $order = [];

        while ($left !== []) {
            $referenced = [];

            foreach ($references as [$child, $parent]) {
                if ($child !== $parent && \in_array($child, $left, true)) {
                    $referenced[$parent] = true;
                }
            }

            $free = array_values(array_filter($left, static fn (string $table): bool => !isset($referenced[$table])));

            if ($free === []) {
                return [...$order, ...$left];
            }

            $order = [...$order, ...$free];
            $left = array_values(array_diff($left, $free));
        }

        return $order;
    }

    /**
     * The site's database server under the run's own prefix. The tables of a run of the same suite that was stopped
     * before it ended are dropped first, then this run's when it ends, however it ends, after everything else of its
     * end ({@see self::atEnd()}), each child before the table it references ({@see self::dropOrder()}).
     */
    private static function onSite(Container $container, string $word): self
    {
        $prefix = $word . bin2hex(random_bytes(3)) . '_';
        $sitePrefix = (string) $container->get('config')->get('dbprefix');

        // A site without a prefix names its tables as the words of a statement: no statement could be told apart.
        if ($sitePrefix === '') {
            self::lacks("The site's tables have no prefix: a run beside them could not tell its statements from the shop's.");
        }

        $db = self::driver($container, $prefix);
        $runTables = static fn (string $pattern): array => array_values(array_filter(
            $db->getTableList(),
            static fn (string $table): bool => preg_match($pattern, $table) === 1,
        ));
        // The run's tables dropped, each child before the table it references, its keys unchecked meanwhile (every one
        // of them goes); a table that will not drop does not keep the others, and is named at the end. A connection a
        // process left in a state that answers no statement (an error inside a result it had not read) is opened anew.
        $drop = static function (array $names) use ($db): void {
            try {
                $db->setQuery('SELECT 1')->execute();
            } catch (\Throwable) {
                $db->disconnect();
            }

            $references = array_map(
                static fn (array $row): array => [(string) $row[0], (string) $row[1]],
                $db->setQuery('SELECT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()')->loadRowList() ?: [],
            );
            $left = [];
            $db->setQuery('SET @alfa_isolated_drop_checks = @@SESSION.foreign_key_checks')->execute();
            $db->setQuery('SET SESSION foreign_key_checks = 0')->execute();

            try {
                foreach (self::dropOrder(tables: $names, references: $references) as $name) {
                    try {
                        // A copy this connection holds of the table (the seam's, a kit engaged on the run's driver) has
                        // its name, and a DROP TABLE drops that copy, the run's table staying (build 88: the tables
                        // every run left were the seam's held ones): the copy goes first, then the table.
                        $db->setQuery('DROP TEMPORARY TABLE IF EXISTS ' . $db->quoteName($name))->execute();
                        $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName($name))->execute();
                    } catch (\Throwable $e) {
                        $left[$name] = ErrorText::of($e);
                    }
                }
            } finally {
                $db->setQuery('SET SESSION foreign_key_checks = @alfa_isolated_drop_checks')->execute();
            }

            if ($left !== []) {
                throw new \RuntimeException('the tables ' . implode(', ', array_keys($left)) . ' were not dropped: ' . (string) reset($left));
            }
        };

        // What an earlier run of the same word left, never a table of the shop's, dropped and named.
        try {
            $swept = array_values(array_filter($runTables('/^' . $word . '[0-9a-f]{6}_/'), static fn (string $table): bool => !str_starts_with($table, $sitePrefix)));
            self::own(static fn () => $drop($swept));
        } catch (\Throwable $e) {
            self::lacks("The site's database cannot be reached: " . ErrorText::of($e));
        }

        if ($swept !== []) {
            fwrite(STDERR, 'IsolatedRun: dropped the ' . \count($swept) . ' tables an earlier run of ' . $word . ' left: ' . implode(', ', $swept) . "\n");
        }

        self::atEnd('the run\'s tables (' . $prefix . ')', static fn () => $drop($runTables('/^' . preg_quote($prefix, '/') . '/')));

        self::makeFolders(word: $word, prefix: $prefix);

        // From here on every statement of the run is guarded, in this process and in every process it starts.
        self::$run = ['prefix' => $prefix, 'site' => $sitePrefix, 'log' => (string) $container->get('config')->get('log_path'), 'base' => self::$base];
        putenv(self::ENV . '=' . json_encode(self::$run));
        self::outsideOf($db);

        return new self(true, $db, ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', $sitePrefix, $swept);
    }

    /**
     * One of a run's folders, relative to the site's root (ITS FILES): its upload folder (media) or its download store
     * (downloads).
     *
     * @param  string  $prefix  The run's prefix: its table prefix on a site, its word and six hex digits in memory.
     * @param  string  $kind    media or downloads.
     */
    public static function folderOf(string $prefix, string $kind = 'media'): string
    {
        return OwnFolders::of(prefix: $prefix, kind: $kind);
    }


    /**
     * The run's upload folder and download store made under the site's tmp, an earlier run's of the word removed first,
     * and removed with their files at the run's end; the folders the run's settings of the component name from now on
     * (uploadFolder(), downloadStore(); ownFolders() and components() keep the rule).
     *
     * @param  string  $word    The run's word.
     * @param  string  $prefix  The run's prefix: its table prefix on a site, its word and six hex digits in memory.
     */
    private static function makeFolders(string $word, string $prefix): void
    {
        try {
            OwnFolders::make(word: $word, prefix: $prefix);
        } catch (\RuntimeException $e) {
            self::fail('The run cannot make its folders: ' . $e->getMessage() . '.');
        }

        self::$folders = $prefix;
    }

    /**
     * The run's upload folder, relative to the site's root, which the run's settings of the component name
     * (media_save_location, ITS FILES); null when no run is on.
     */
    public static function uploadFolder(): ?string
    {
        return self::$folders === null ? null : OwnFolders::upload();
    }

    /**
     * The run's download store, its whole path, which the run's settings of the component name (downloads_storage_path,
     * ITS FILES); null when no run is on.
     */
    public static function downloadStore(): ?string
    {
        return self::$folders === null ? null : OwnFolders::store();
    }

    /**
     * Joomla's components as a suite of the run sets them in memory: the records given, keyed by their option, whose
     * component's settings take the run's upload folder and download store beside the suite's own (the component's
     * record made, its settings the two folders alone, when the suite gives none), set by Components::set(), the one
     * place that writes them.
     *
     * @param  array<string, ComponentRecord>  $records  The records, keyed by option ('com_alfa', 'com_media').
     *
     * @throws \LogicException When no run is on: a suite of a run calls it after start().
     */
    public static function components(array $records): void
    {
        if (self::uploadFolder() === null) {
            throw new \LogicException('IsolatedRun::components(): no run is on; start() first');
        }

        $alfa = $records['com_alfa'] ?? new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']);
        $alfa->setParams(json_encode(OwnFolders::settings(settings: $alfa->getParams()->toArray())));
        $records['com_alfa'] = $alfa;
        Components::set($records);
    }

    /**
     * SQLite in memory, in Joomla's container in place of the site's database; the run's folders under the root given
     * (ITS FILES), as on a site: a root the runner runs from is a shop's.
     *
     * @param  Container  $container  Joomla's container.
     * @param  string     $word       The run's word.
     */
    private static function inMemory(Container $container, string $word): self
    {
        self::makeFolders(word: $word, prefix: $word . bin2hex(random_bytes(3)) . '_');
        // Joomla's components until the suite sets its own (components()): the component's settings the run's folders.
        self::components([]);

        $db = new IsolatedSqlite(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);
        $resources = new \ReflectionProperty(Container::class, 'resources');
        $resources->setValue($container, [DatabaseInterface::class => new ContainerResource(
            $container,
            $db,
            ContainerResource::SHARE | ContainerResource::PROTECT,
        )] + $resources->getValue($container));

        return new self(false, $db, '');
    }

    /**
     * The run's log folder, of its own in the system's temporary folder, removed with its files when the run ends. The
     * folders an earlier run of the same word left (a run killed before its end) are removed first, and named.
     */
    private static function logFolder(string $word): string
    {
        $left = glob(sys_get_temp_dir() . '/' . $word . '-log-*', GLOB_ONLYDIR) ?: [];
        array_map([ProcessEnd::class, 'removeTree'], $left);

        if ($left !== []) {
            fwrite(STDERR, 'IsolatedRun: removed the log folders an earlier run of ' . $word . ' left: ' . implode(', ', array_map('basename', $left)) . "\n");
        }

        $folder = sys_get_temp_dir() . '/' . $word . '-log-' . bin2hex(random_bytes(3));

        if (!mkdir($folder, 0700)) {
            self::fail("The run's log folder {$folder} cannot be made.");
        }

        ProcessEnd::folder($folder);

        return $folder;
    }

    /**
     * Work for the run's end, done in the process that started the run alone, after everything else that process does
     * at its end and however it ends but by SIGKILL (harness ProcessEnd): after every shutdown function a suite
     * registers and the work the harness's helpers queue for their own end (OwnShop, OwnProduct, ProcessSeam), whose
     * statements still find the run's tables; after a failure's exit, an uncaught exception, a
     * fatal error, a shutdown function that exits or throws, and SIGTERM, SIGINT or SIGHUP. A process forked from the
     * run's does nothing here: the run is its parent's. A run SIGKILL stopped is swept by the next run of its word.
     *
     * @param string   $what What the work removes, as a failure names it.
     * @param \Closure $work The work.
     */
    private static function atEnd(string $what, \Closure $work): void
    {
        ProcessEnd::last(what: $what, work: $work);
    }

    /**
     * What the machine lacks for the run (PHP's pdo_sqlite, a SQLite of the version the run needs, a site's MySQL, a
     * database that answers): the suite is skipped for its environment, exit 2, saying why.
     *
     * @param  string  $reason  What it lacks.
     */
    private static function lacks(string $reason): never
    {
        fwrite(STDERR, $reason . "\n");
        exit(2);
    }

    /**
     * The suite's own mistake (a word the run cannot take, a table the install SQL does not make, a name past MySQL's
     * length) or a run that cannot make what it needs: a failure of the suite, named, never an environment skip (build
     * 92: four suites with a word of the wrong form were skipped, exit 2, in every build since 88 and never ran).
     *
     * @param  string  $reason  What failed.
     */
    private static function fail(string $reason): never
    {
        echo '  FAIL the run: ' . $reason . "\n";
        fwrite(STDERR, $reason . "\n");
        exit(1);
    }
}

/**
 * The run's statements on the site's MySQL, each through the guard before it is prepared or run (IsolatedRun::guard()):
 * Joomla replaces a statement's prefix before either.
 */
trait IsolatedStatements
{
    public function replacePrefix($sql, $prefix = '#__')
    {
        $sql = parent::replacePrefix($sql, $prefix);
        IsolatedRun::guard($sql);

        return $sql;
    }
}

/** Joomla's MySQLi driver, guarded. */
final class IsolatedMysqli extends MysqliDriver
{
    use IsolatedStatements;
}

/** Joomla's PDO MySQL driver, guarded. */
final class IsolatedMysql extends MysqlDriver
{
    use IsolatedStatements;
}

/**
 * SQLite, with the statements of MySQL the component speaks said in its words: the list of tables, all of them or those
 * whose name is like a pattern (SHOW TABLES LIKE, as the harness's kits list a prefix's tables), a table's columns,
 * a table's columns as information_schema lists them (the language sync reads them before it adds one), a language table
 * made with MySQL's column words and table options, a row written or updated in one statement, MySQL's UTC time in
 * every form (it marks a product for its rebuild and dates the background work), a date some days on, and a read that
 * locks its rows (FOR UPDATE, FOR SHARE, LOCK IN SHARE MODE), which SQLite has no need of: one writer holds the whole
 * database for its transaction. A new record's key written as 0, as Joomla's Table writes it, takes the next number, as
 * MySQL's AUTO_INCREMENT gives it; SQLite would keep the 0. A list joined with MySQL's comma separator (GROUP_CONCAT
 * ... SEPARATOR ','), which is SQLite's own. A row written by its assignments (INSERT INTO ... SET). MySQL's equality
 * that takes NULL as a value (<=>), SQLite's IS. A row skipped when its key is taken (INSERT IGNORE), SQLite's INSERT OR
 * IGNORE. MySQL's named locks (GET_LOCK, RELEASE_LOCK, IS_FREE_LOCK, IS_USED_LOCK)
 * are always free and always taken: the run is one connection, which no other process shares.
 */
final class IsolatedSqlite extends SqliteDriver
{
    public function connect()
    {
        if ($this->connection) {
            return;
        }

        parent::connect();
        $this->connection->sqliteCreateFunction('GET_LOCK', static fn (mixed $name, mixed $wait): int => 1, 2);
        $this->connection->sqliteCreateFunction('RELEASE_LOCK', static fn (mixed $name): int => 1, 1);
        $this->connection->sqliteCreateFunction('IS_FREE_LOCK', static fn (mixed $name): int => 1, 1);
        $this->connection->sqliteCreateFunction('IS_USED_LOCK', static fn (mixed $name): mixed => null, 1);
    }

    public function insertObject($table, &$object, $key = null)
    {
        if (\is_string($key) && isset($object->$key) && (string) $object->$key === '0') {
            unset($object->$key);
        }

        return parent::insertObject($table, $object, $key);
    }

    public function replacePrefix($sql, $prefix = '#__')
    {
        $sql = (string) preg_replace_callback(
            '/DATE_ADD\((.+?), INTERVAL (.+?) DAY\)/',
            static fn (array $m): string => 'datetime(' . $m[1] . ", '+' || (" . $m[2] . ") || ' days')",
            (string) preg_replace(
                ['/\bUTC_TIMESTAMP\b(\(\d*\))?/', '/\s+(FOR UPDATE|FOR SHARE|LOCK IN SHARE MODE)$/', "/\\s+SEPARATOR\\s+','\\)/", '/\s<=>\s/', '/^INSERT IGNORE\b/'],
                ["strftime('%Y-%m-%d %H:%M:%f', 'now')", '', ')', ' IS ', 'INSERT OR IGNORE'],
                trim((string) parent::replacePrefix($sql, $prefix)),
            ),
        );

        // SQLite's own table, which keeps the numbers its tables go on from, is none of the run's.
        if ($sql === 'SHOW TABLES') {
            return "SELECT name FROM sqlite_master WHERE type = 'table' AND name <> 'sqlite_sequence' ORDER BY name";
        }

        // A pattern as MySQL takes it: _ and % its wildcards, a backslash before either for itself.
        if (preg_match("/^SHOW TABLES LIKE ('(?:[^']|'')*')$/", $sql, $like) === 1) {
            return "SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE " . $like[1] . " ESCAPE '\\' ORDER BY name";
        }

        if (preg_match('/^SHOW COLUMNS FROM `([a-z0-9_]+)`$/', $sql, $table) === 1) {
            return "SELECT name FROM pragma_table_info('" . $table[1] . "')";
        }

        if (preg_match("/^SELECT COLUMN_NAME FROM information_schema\\.COLUMNS WHERE TABLE_SCHEMA = DATABASE\\(\\) AND TABLE_NAME = '([a-z0-9_]+)'$/", (string) preg_replace('/\s+/', ' ', $sql), $table) === 1) {
            return "SELECT name FROM pragma_table_info('" . $table[1] . "')";
        }

        if (str_starts_with($sql, 'CREATE TABLE IF NOT EXISTS ')) {
            return (string) preg_replace(['/\s+UNSIGNED\b/', '/\)\s*ENGINE=\w+ DEFAULT CHARSET=\w+ COLLATE=\w+$/'], ['', ')'], $sql);
        }

        // A row written by its assignments, INSERT INTO t SET a = 1, b = 'x': said with its columns and values.
        if (preg_match('/^INSERT INTO (\S+)\s+SET\s+(.*)$/s', $sql, $insert) === 1
            && preg_match_all("/\\G\\s*(`\\w+`)\\s*=\\s*('(?:[^']|'')*'|[^,']+?)\\s*(?:,|$)/s", $insert[2], $pairs) > 0
            && implode('', $pairs[0]) === $insert[2]) {
            return 'INSERT INTO ' . $insert[1] . ' (' . implode(', ', $pairs[1]) . ') VALUES (' . implode(', ', $pairs[2]) . ')';
        }

        if (preg_match('/^(INSERT INTO \S+ \((`\w+`).*?\) VALUES \(.*\)) ON DUPLICATE KEY UPDATE (.*)$/s', $sql, $upsert) === 1) {
            return $upsert[1] . ' ON CONFLICT(' . $upsert[2] . ') DO UPDATE SET ' . preg_replace('/VALUES\((`\w+`)\)/', 'excluded.$1', $upsert[3]);
        }

        return $sql;
    }
}

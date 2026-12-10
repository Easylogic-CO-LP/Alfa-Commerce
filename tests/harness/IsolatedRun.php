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
 * queues behind it, a worker the suite talks to) holds what its orders reach under its prefix, as the shop has it, its
 * definition and its rows: heldOrders() lays the orders and the catalogue (HeldOrders, HeldCatalogue), what their code
 * reads (HeldOrders::LEFT), Joomla's groups and what each may do (ACCESS), the runner's tables and what the product
 * derives from them (ProcessSeam::copies(): the runner's queues empty), and every other table of the component empty.
 * A table's foreign keys come with it, pointing at the run's tables, and the tables they point at come too.
 *
 * ITS PROCESSES. Every process the run starts inherits it (ENV). A worker adopts it after Joomla's framework.php, before
 * anything reads the database (adopt()), and states the prefix it is on with its ready line (adoption()); SuiteWorker
 * refuses a worker that booted on the shop's tables (adopted()), so nothing it would run reaches them.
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
 *   $run->heldOrders();         // the orders and the catalogue as the shop has them, the component's other tables empty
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

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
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

    /** Joomla's tables of the users' groups and of what each group may do, which every permission check reads. */
    public const ACCESS = ['assets', 'usergroups', 'viewlevels', 'user_usergroup_map'];

    /** A table of a run, by its prefix: the run's word, six hex digits, _. */
    private const RUN_TABLE = '/^z[a-z]{2,10}[0-9a-f]{6}_/';

    /** @var array{prefix: string, site: string, log: string}|null The run this process is on, null when none. */
    private static ?array $run = null;

    /** @var array<string, true> Every table outside the run's prefix, by its name in lowercase: a statement naming one is refused. */
    private static array $outside = [];

    /** True while the run itself names tables outside its prefix: laying its own from the shop's, dropping a stopped run's. */
    private static bool $own = false;

    /**
     * The SQLite the words of IsolatedSqlite need: SHOW COLUMNS is said by pragma_table_info(), from 3.16 on, and
     * ON DUPLICATE KEY UPDATE by ON CONFLICT ... DO UPDATE, from 3.24 on.
     */
    private const SQLITE = '3.24.0';

    /**
     * @param  bool               $onSite      Whether the run is on the site's own database server.
     * @param  DatabaseInterface  $db          The run's database, Joomla's own for the run.
     * @param  string             $options     The table options of a table the suite makes itself: MySQL's InnoDB in
     *                                         utf8mb4, as Joomla makes its own, or none on SQLite.
     * @param  string             $sitePrefix  The site's own table prefix, on a site; '' on SQLite.
     */
    private function __construct(
        public readonly bool $onSite,
        public readonly DatabaseInterface $db,
        public readonly string $options,
        private readonly string $sitePrefix = '',
    ) {
    }

    /**
     * The run's configuration and database, before anything reads them: the site's configuration (on a site) or one
     * for SQLite in memory, the suite's settings over it, the run's log folder as Joomla's log path, and the database.
     * A run that cannot start ends with 2 and says why.
     *
     * @param  string                $docroot    The Joomla docroot the suite runs on.
     * @param  bool                  $installed  Whether the suite is the installed copy's (no administrator/src beside it).
     * @param  string                $word       The suite's own word, z and lowercase letters, that starts its tables' prefix.
     * @param  array<string, mixed>  $settings   The configuration values the suite sets over the site's.
     */
    public static function start(string $docroot, bool $installed, string $word, array $settings): self
    {
        if (preg_match('/^z[a-z]{2,10}$/', $word) !== 1) {
            self::stop("The run's word {$word} is not z and two to ten lowercase letters.");
        }

        $siteConfig = $docroot . '/configuration.php';
        $onSite = $installed && is_file($siteConfig)
            && preg_match('/\\$dbtype\\s*=\\s*[\'"](mysqli|mysql|pdomysql)[\'"]/i', (string) file_get_contents($siteConfig)) === 1;

        if ($onSite) {
            require_once $siteConfig;
        } else {
            if (!class_exists(\PDO::class) || !\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
                self::stop("PHP's pdo_sqlite is needed: the run's tables are made on SQLite in memory.");
            }

            if (version_compare((string) (new \PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn(), self::SQLITE, '<')) {
                self::stop('SQLite ' . self::SQLITE . " or later is needed: the run says MySQL's SHOW COLUMNS by its pragma_table_info() and ON DUPLICATE KEY UPDATE by its ON CONFLICT.");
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
        $config = $container->get('config');

        foreach (['log_path' => self::logFolder($word)] + $settings as $name => $value) {
            $config->set($name, $value);
        }

        return $onSite ? self::onSite($container, $word) : self::inMemory($container);
    }

    /**
     * The component's own tables, from its install SQL: the ones named, or every one it makes. On MySQL its own
     * statements, split as Joomla's installer splits the file, comments left out, each named constraint (a foreign key)
     * named with the run's prefix: InnoDB keeps a constraint's name once per database, so a table keeping the name of
     * the shop's own beside it is refused (errno 121). The keys are kept, with what they do on a delete. On SQLite in SQLite's words: no keys,
     * comments, character sets or engine options, a column that numbers itself an INTEGER PRIMARY KEY, an enum a TEXT,
     * MySQL's current_timestamp() SQLite's CURRENT_TIMESTAMP, and a column MySQL computes (GENERATED ALWAYS AS) a plain
     * column, which SQLite leaves empty: a suite that reads one runs on MySQL. A table named that the install SQL does
     * not make, or none made at all, ends the run with 2.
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
            self::stop('Not in the install SQL: ' . implode(', ', $unknown));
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
            // A column that numbers itself is SQLite's INTEGER PRIMARY KEY; its PRIMARY KEY line then goes.
            $numbered = preg_match('/^\s*`(\w+)`[^\n]*AUTO_INCREMENT/m', $body, $own) === 1 ? $own[1] : null;

            foreach (explode("\n", $body) as $line) {
                $line = trim($line);

                // A key, and the lines a foreign key goes on with.
                if ($line === '' || str_starts_with($line, '--') || preg_match('/^((UNIQUE |FULLTEXT |SPATIAL )?(KEY|INDEX|CONSTRAINT|FOREIGN KEY)|REFERENCES|ON (DELETE|UPDATE))\b/', $line) === 1
                    || ($numbered !== null && str_starts_with($line, 'PRIMARY KEY'))) {
                    continue;
                }

                if ($numbered !== null && str_starts_with($line, '`' . $numbered . '`')) {
                    $columns[] = '`' . $numbered . '` INTEGER PRIMARY KEY';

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
            self::stop('The install SQL ' . $installSql . ' makes no table.');
        }
    }

    /**
     * A CREATE TABLE statement with each named constraint named with the run's prefix (#__, which the database
     * replaces), as its tables are. A name that would pass MySQL's 64 characters ends the run with 2.
     *
     * @param  string  $statement  The statement, as the install SQL writes it.
     * @param  string  $prefix     The run's table prefix.
     */
    public static function ownConstraints(string $statement, string $prefix): string
    {
        return (string) preg_replace_callback('/\bCONSTRAINT\s+`(\w+)`/i', static function (array $named) use ($prefix): string {
            if (\strlen($prefix . $named[1]) > 64) {
                self::stop("The constraint {$named[1]} under the run's prefix {$prefix} passes MySQL's 64 characters.");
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
     */
    public function siteTables(): void
    {
        if (!$this->onSite) {
            return;
        }

        $prefix = $this->db->getPrefix();
        $tables = $this->db->setQuery("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->loadColumn() ?: [];

        self::own(function () use ($tables, $prefix): void {
            foreach ($tables as $table) {
                $name = substr((string) $table, \strlen($this->sitePrefix));

                if (!str_starts_with((string) $table, $this->sitePrefix) || preg_match(self::RUN_TABLE, (string) $table) === 1
                    || str_starts_with($name, 'alfa_') || \in_array($prefix . $name, $tables, true)) {
                    continue;
                }

                $this->db->setQuery('CREATE TABLE ' . $this->db->quoteName($prefix . $name) . ' LIKE ' . $this->db->quoteName((string) $table))->execute();
            }
        });
    }

    /**
     * The orders and the catalogue under the run's prefix, as the shop has them, for a run whose processes work
     * together: the tables HeldOrders and HeldCatalogue hold, what their code reads (HeldOrders::LEFT), Joomla's
     * groups and what each may do (ACCESS), the runner's tables and what the product derives from them
     * (ProcessSeam::copies()), each with the shop's definition and rows, the runner's queues (ProcessSeam::RUNNER_EMPTY)
     * empty; and every other table of the component, empty. Called once, before siteTables().
     *
     * @return list<string> The tables laid, without the prefix.
     */
    public function heldOrders(): array
    {
        require_once __DIR__ . '/HeldOrders.php';

        $listed = array_map('strval', $this->db->setQuery("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->loadColumn() ?: []);
        $held = ProcessSeam::copies([
            ...HeldCatalogue::tables(listed: $listed, prefix: $this->sitePrefix),
            ...HeldOrders::tables(listed: $listed, prefix: $this->sitePrefix),
            ...array_keys(HeldOrders::LEFT),
            ...self::ACCESS,
        ]);
        $component = array_map(
            fn (string $table): string => substr($table, \strlen($this->sitePrefix)),
            array_filter($listed, fn (string $table): bool => str_starts_with($table, $this->sitePrefix . 'alfa_')),
        );

        return $this->shopTables(tables: [...$held, ...$component], empty: [...ProcessSeam::RUNNER_EMPTY, ...array_diff($component, $held)]);
    }

    /**
     * Tables of the shop under the run's prefix, as the shop has them: each with the shop's definition (SHOW CREATE
     * TABLE), its foreign keys named with the run's prefix (ownConstraints()) and pointing at the run's tables, which
     * come too; and with the shop's rows, but a table named among the empty ones. A table the site does not have, or the
     * run has already, is passed over.
     *
     * @param  list<string>  $tables  The tables laid with their rows, without the prefix.
     * @param  list<string>  $empty   The tables laid without them, named here or there.
     *
     * @return list<string> The tables laid, without the prefix, sorted.
     */
    public function shopTables(array $tables, array $empty = []): array
    {
        if (!$this->onSite) {
            self::stop("The shop's tables are laid on a site's MySQL only: run the installed copy.");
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

        // The tables a laid table's foreign keys point at come with their rows: a child row needs its parent.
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
                    $rows[$parent] = !isset($empty[$parent]);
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
                        $columns = array_map(
                            static fn (array $column): string => $db->quoteName((string) $column['Field']),
                            array_filter($db->setQuery('SHOW COLUMNS FROM ' . $shop)->loadAssocList() ?: [], static fn (array $column): bool => stripos((string) $column['Extra'], 'GENERATED') === false),
                        );
                        $list = implode(', ', $columns);
                        $db->setQuery('INSERT INTO ' . $db->quoteName($run . $table) . ' (' . $list . ') SELECT ' . $list . ' FROM ' . $shop)->execute();
                    }
                }
            } finally {
                $db->setQuery('SET SESSION foreign_key_checks = @alfa_isolated_checks')->execute();
            }
        });

        $laid = array_map('strval', array_keys($rows));
        sort($laid);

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

        if (!\is_array($stated) || !isset($stated['prefix'], $stated['site'], $stated['log'])) {
            return;
        }

        $container = Factory::getContainer();
        $config = $container->get('config');

        if ((string) $config->get('dbprefix') !== (string) $stated['site']) {
            throw new \RuntimeException('IsolatedRun: this process boots a site whose tables are not the run\'s shop');
        }

        $config->set('log_path', (string) $stated['log']);
        $db = self::driver($container, (string) $stated['prefix']);
        self::$run = ['prefix' => (string) $stated['prefix'], 'site' => (string) $stated['site'], 'log' => (string) $stated['log']];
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

        $db = match ($type) {
            'mysqli' => new IsolatedMysqli($options),
            'mysql' => new IsolatedMysql($options),
            default => self::stop("The site's database is {$type}: a run on a site is on MySQL."),
        };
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
     * before it ended are dropped first, then this run's when it ends, however it ends, each child before the table it
     * references ({@see self::dropOrder()}).
     */
    private static function onSite(Container $container, string $word): self
    {
        $prefix = $word . bin2hex(random_bytes(3)) . '_';
        $sitePrefix = (string) $container->get('config')->get('dbprefix');

        // A site without a prefix names its tables as the words of a statement: no statement could be told apart.
        if ($sitePrefix === '') {
            self::stop("The site's tables have no prefix: a run beside them could not tell its statements from the shop's.");
        }

        $db = self::driver($container, $prefix);
        $runTables = static fn (string $pattern): array => array_values(array_filter(
            $db->getTableList(),
            static fn (string $table): bool => preg_match($pattern, $table) === 1,
        ));
        $drop = static function (array $names) use ($db): void {
            $references = array_map(
                static fn (array $row): array => [(string) $row[0], (string) $row[1]],
                $db->setQuery('SELECT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()')->loadRowList() ?: [],
            );

            foreach (self::dropOrder(tables: $names, references: $references) as $name) {
                $db->setQuery('DROP TABLE IF EXISTS ' . $db->quoteName($name))->execute();
            }
        };

        try {
            self::own(static fn () => $drop($runTables('/^' . $word . '[0-9a-f]{6}_/')));
        } catch (\Throwable $e) {
            self::stop("The site's database cannot be reached: " . ErrorText::of($e));
        }

        register_shutdown_function(static fn () => $drop($runTables('/^' . preg_quote($prefix, '/') . '/')));

        // From here on every statement of the run is guarded, in this process and in every process it starts.
        self::$run = ['prefix' => $prefix, 'site' => $sitePrefix, 'log' => (string) $container->get('config')->get('log_path')];
        putenv(self::ENV . '=' . json_encode(self::$run));
        self::outsideOf($db);

        return new self(true, $db, ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci', $sitePrefix);
    }

    /** SQLite in memory, in Joomla's container in place of the site's database. */
    private static function inMemory(Container $container): self
    {
        $db = new IsolatedSqlite(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'x_']);
        $resources = new \ReflectionProperty(Container::class, 'resources');
        $resources->setValue($container, [DatabaseInterface::class => new ContainerResource(
            $container,
            $db,
            ContainerResource::SHARE | ContainerResource::PROTECT,
        )] + $resources->getValue($container));

        return new self(false, $db, '');
    }

    /** The run's log folder, of its own in the system's temporary folder, removed with its files when the run ends. */
    private static function logFolder(string $word): string
    {
        $folder = sys_get_temp_dir() . '/' . $word . '-log-' . bin2hex(random_bytes(3));

        if (!mkdir($folder, 0700)) {
            self::stop("The run's log folder {$folder} cannot be made.");
        }

        register_shutdown_function(static function () use ($folder): void {
            foreach (scandir($folder) ?: [] as $file) {
                if ($file !== '.' && $file !== '..') {
                    unlink($folder . '/' . $file);
                }
            }

            rmdir($folder);
        });

        return $folder;
    }

    private static function stop(string $reason): never
    {
        fwrite(STDERR, $reason . "\n");
        exit(2);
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
 * SQLite, with the statements of MySQL the component speaks said in its words: the list of tables, a table's columns,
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

        if ($sql === 'SHOW TABLES') {
            return "SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name";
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

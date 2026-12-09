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
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Sqlite\SqliteDriver;
use Joomla\DI\Container;
use Joomla\DI\ContainerResource;

final class IsolatedRun
{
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

        foreach ($tables as $table) {
            $name = substr((string) $table, \strlen($this->sitePrefix));

            if (!str_starts_with((string) $table, $this->sitePrefix) || preg_match('/^z[a-z]{2,10}[0-9a-f]{6}_/', (string) $table) === 1
                || str_starts_with($name, 'alfa_') || \in_array($prefix . $name, $tables, true)) {
                continue;
            }

            $this->db->setQuery('CREATE TABLE ' . $this->db->quoteName($prefix . $name) . ' LIKE ' . $this->db->quoteName((string) $table))->execute();
        }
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
        $container->get('config')->set('dbprefix', $prefix);
        $db = $container->get(DatabaseInterface::class);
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
            $drop($runTables('/^' . $word . '[0-9a-f]{6}_/'));
        } catch (\Throwable $e) {
            self::stop("The site's database cannot be reached: " . ErrorText::of($e));
        }

        register_shutdown_function(static fn () => $drop($runTables('/^' . preg_quote($prefix, '/') . '/')));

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

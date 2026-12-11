<?php

/**
 * TEST ONLY: the default seal of every PHP process of a suite: a statement that writes or locks rows of a table of the
 * shop's is refused before it runs, unless the process owns that table.
 *
 * WHY THIS EXISTS. A suite keeps the shop's rows as they are by working on a run of its own tables (harness
 * IsolatedRun) or on copies of the shop's under the seal (harness ProcessSeam). A process that writes the shop's tables
 * before either, or without either, was stopped by nothing: a benchmark wrote 2,000 products into the shop's tables
 * inside a rolled-back transaction, a path no maker's refusal sees. The rule: no process of a suite writes a table of the
 * shop's, not even a row of the suite's own, on any site (a site laid fresh for the run included).
 *
 * WHAT IT DOES. SuiteStart attaches it (tests/harness/SuiteStart.php) once Joomla's container stands with Joomla's
 * configuration, and the harness's first step on the database begins it at the latest (begin()): the site's database
 * driver, as Joomla's container makes it, gets a watch (a query monitor) before every statement, keyed to the site's
 * table prefix as the configuration names it at that moment, before a run takes the prefix of its own. At the first
 * statement of the driver that names #__session the watch holds that table as an empty copy of the process's own, so
 * the row Joomla writes for the process's session, and its removal, stay in the process; never while the driver
 * connects, whose own statement comes before it selects its database (build 90: a copy made there failed with "No
 * database selected", the failure left the driver connected to no database, and 76 suites stopped on it). A statement that writes or locks rows (reaches()) of a table
 * of the site's prefix the process does not own is refused before it runs, and named: what it is (a write, or a locked
 * read: a locking SELECT, or a write into a table of the process's own that reads the shop's), the tables, the
 * process's script and the statement's first 160 characters, on the error output and, where the runner names one
 * (RECORD), in the suite's record, which the runner prints under the suite's line (SEAL). What a connection may write
 * is the one rule, lets(): a temporary table made on that connection (the session's copy among them), a table of the
 * run the process is on, and on the seam's connection what the seam holds there (ProcessSeam); never a table made
 * among the shop's, which a process that dies leaves behind. ProcessSeam's own seal
 * ends with unseal(); this one does not end.
 *
 * EVERY CONNECTION. A process opens more connections to the site's database than Joomla's own: a second connection to
 * read the shop's tables as committed, the census's, a run's driver, a connection a lock-holding child opens. Each comes
 * in by one way, watched as Joomla's driver is (build 88: a suite planted rows in the shop's tables on a second
 * connection, which nothing saw): watched() for a Joomla driver the harness or a suite makes, mysqli() for a connection
 * of PHP's own. tests/setup/default-seal-suite.php [DS9] fails a file of the harness or of a suite that opens a
 * connection to MySQL any other way. A connection's temporary tables are its own: another connection's statement
 * naming the same name reaches the shop's table.
 *
 * What it does not see: a connection the product's own code opens (SchemaChange, which runs on a run's prefix in the
 * suites that reach it), the statements of a driver whose monitor a suite replaced itself (ProcessSeam::monitored()
 * keeps the seal's step), and the statements Joomla's driver ran before the watch came (said first, LATE).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Monitor\DebugMonitor;
use Joomla\DI\Container;
use Joomla\DI\ContainerResource;

final class DefaultSeal
{
    /** The environment variable that names the suite's record of refusals to a process and the processes it starts. */
    public const RECORD = 'ALFA_SEAL_RECORD';

    /** A statement that writes a table of the shop's, refused. */
    public const WRITE = 'write';

    /**
     * A locking read, refused, and a write whose own table is the process's (a table outside the site's prefix, a
     * temporary one, a copy) and which reads tables of the site's prefix, which InnoDB reads under locks: the tables
     * named are read, not written.
     */
    public const LOCKED_READ = 'locked read';

    /**
     * What the first statement a watch saw records, where the driver ran statements before the watch came: how many
     * it could not see. SuiteStart's loader is asked only for the classes Joomla's own loaders do not know, so Joomla
     * can make the site's driver and run statements on it before the container point SuiteStart reaches. Not a refusal.
     */
    public const LATE = 'seal began late';

    /** @var string The site's table prefix, as the configuration named it when the watch was attached. */
    private static string $prefix = '';

    /** @var array<string, true> The lines this process wrote to the record already. */
    private static array $written = [];

    /** @var list<string> Every refusal of this process, as its statement threw it (refusals()). */
    private static array $refusals = [];

    /**
     * Every connection watched, by the connection: the site's prefix its statements are judged by, whether it holds the
     * process's session (Joomla's own driver), and the temporary tables made on it, which only it sees.
     *
     * @var \WeakMap<object, array{prefix: string, session: bool, temporary: array<string, true>, consistent: bool}>|null
     */
    private static ?\WeakMap $connections = null;

    /** How many statements the site's driver ran before its watch came, said with the first one it saw (LATE). */
    private static int $unseen = 0;

    /** The container whose database driver is watched, once the seal is attached. */
    private static ?Container $container = null;

    /** Whether a failure of the seal's own work was said, once. */
    private static bool $said = false;

    /**
     * Attach the watch to the site's database driver as Joomla's container makes it, now when it is made already.
     *
     * @param Container $container Joomla's container, its configuration in it.
     *
     * @return bool Whether the seal is attached, so SuiteStart asks look() from then on.
     */
    public static function attach(Container $container): bool
    {
        if (!$container->has('config')) {
            return false;
        }

        // The site's prefix: a process on a run (IsolatedRun::adopt()) has the run's in its configuration by now.
        $site = class_exists('IsolatedRun', false) ? IsolatedRun::site() : null;
        $prefix = $site ?? (string) $container->get('config')->get('dbprefix');

        if ($prefix === '') {
            return false;
        }

        self::$prefix = $prefix;
        self::$container = $container;
        $resources = new \ReflectionProperty(Container::class, 'resources');
        $all = $resources->getValue($container);
        $found = $all[DatabaseInterface::class] ?? null;

        if ($found instanceof ContainerResource && self::made($found) === null) {
            // Joomla's database service is protected: its place is taken as the container keeps it, the driver made by
            // Joomla's own service and watched as it comes.
            $all[DatabaseInterface::class] = new ContainerResource(
                $container,
                static function () use ($found): mixed {
                    $made = $found->getInstance();

                    if ($made instanceof DatabaseDriver) {
                        self::own($made);
                    }

                    return $made;
                },
                ContainerResource::SHARE | ContainerResource::PROTECT,
            );
            $resources->setValue($container, $all);
        }

        self::look();

        return true;
    }

    /**
     * The seal begun at a harness's first step on the database (ProcessSeam::engage(), IsolatedRun::start()), where
     * SuiteStart has not attached it yet: its loader is asked only for the classes Joomla's own loaders do not know, so
     * a suite that writes before the first of them would go unseen. Nothing when Joomla's container does not stand.
     */
    public static function begin(): void
    {
        if (self::$container === null) {
            $container = class_exists(\Joomla\CMS\Factory::class, false) ? (new \ReflectionProperty(\Joomla\CMS\Factory::class, 'container'))->getValue() : null;

            if (!$container instanceof Container || !self::attach($container)) {
                return;
            }
        }

        self::look();
    }

    /**
     * Watch the driver Joomla's container holds, if it is the site's and not watched yet: SuiteStart asks at each class
     * PHP loads once the seal is attached, as the driver may have been made while the record was attached (the first
     * class loaded once the container stands can be one the database service itself loads). A driver's first statement
     * loads classes of its own first (its query, its statement), so no statement of the site's driver goes unseen.
     */
    public static function look(): void
    {
        if (self::$container === null) {
            return;
        }

        $found = (new \ReflectionProperty(Container::class, 'resources'))->getValue(self::$container)[DatabaseInterface::class] ?? null;
        $made = $found instanceof ContainerResource ? self::made($found) : null;

        if ($made instanceof DatabaseDriver) {
            self::own($made);
        }
    }

    /** The object a resource of the container made already, if any. */
    private static function made(ContainerResource $resource): mixed
    {
        return (new \ReflectionProperty(ContainerResource::class, 'instance'))->getValue($resource);
    }

    /**
     * Watch Joomla's own driver of the site's MySQL, the one the process's session is kept on (look()).
     *
     * @param DatabaseDriver $db The driver.
     */
    private static function own(DatabaseDriver $db): void
    {
        // The site's driver alone: a run's own driver, which the container holds once the run starts, came in through
        // watched() when the run made it (IsolatedRun).
        if (self::$prefix === '' || $db->getPrefix() !== self::$prefix || $db->getServerType() !== 'mysql' || self::state($db) !== null) {
            return;
        }

        self::$unseen = (int) $db->getCount();
        self::watchOn(db: $db, prefix: self::$prefix, session: true);
    }

    /**
     * The one way in for a Joomla driver the harness or a suite makes to MySQL (the header, EVERY CONNECTION): watched
     * from its first statement as Joomla's own is, its statements judged by the site's prefix. A driver of another kind
     * (SQLite in memory) is not the site's database and comes back as it went.
     *
     * @template T of DatabaseInterface
     *
     * @param T $db The driver, made and not yet used.
     *
     * @return T The same driver.
     *
     * @since  2.3.0
     */
    public static function watched(DatabaseInterface $db): DatabaseInterface
    {
        if (!$db instanceof DatabaseDriver || $db->getServerType() !== 'mysql' || self::state($db) !== null) {
            return $db;
        }

        // The site's prefix, from Joomla's configuration where the container stands; else the driver's own.
        self::begin();
        self::watchOn(db: $db, prefix: self::$prefix !== '' ? self::$prefix : (string) $db->getPrefix(), session: false);

        return $db;
    }

    /**
     * The one way in for a connection of PHP's own to MySQL (the header, EVERY CONNECTION), as a child that holds a
     * lock opens it: every statement it runs judged by the site's prefix given.
     *
     * @param string $host     The server, as Joomla's configuration names it: a port or a socket after a colon.
     * @param string $user     The account.
     * @param string $password Its password.
     * @param string $database The site's database.
     * @param string $prefix   The site's table prefix, which the statements are judged by.
     *
     * @return \mysqli The connection, open.
     *
     * @since  2.3.0
     */
    public static function mysqli(string $host, string $user, string $password, string $database, string $prefix): \mysqli
    {
        // Its own file, loaded only here, as the watch's.
        require_once __DIR__ . '/DefaultSealMysqli.php';
        $port = null;
        $socket = null;

        if (preg_match('/^(.+):(\d+)$/', $host, $part) === 1) {
            [$host, $port] = [$part[1], (int) $part[2]];
        } elseif (preg_match('/^(.*):(\/.+)$/', $host, $part) === 1) {
            [$host, $socket] = [$part[1] === '' ? 'localhost' : $part[1], $part[2]];
        }

        $connection = new DefaultSealMysqli($host, $user, $password, $database, $port, $socket);
        self::register(connection: $connection, prefix: $prefix, session: false);

        return $connection;
    }

    /**
     * Put the watch on a driver: the monitor it has keeps every statement the seal lets run, after the seal's step;
     * Joomla's debug monitor, which keeps every statement of a long suite in memory, goes (DebugMonitorOff).
     *
     * @param DatabaseDriver $db      The driver.
     * @param string         $prefix  The site's prefix its statements are judged by.
     * @param bool           $session Whether it is Joomla's own driver, which keeps the process's session.
     */
    private static function watchOn(DatabaseDriver $db, string $prefix, bool $session): void
    {
        $kept = $db->getMonitor();
        // Its own file, loaded only here: this one loads where Joomla's classes do not (the runner, SuiteRun).
        require_once __DIR__ . '/DefaultSealWatch.php';
        self::register(connection: $db, prefix: $prefix, session: $session);
        $db->setMonitor(new DefaultSealWatch(db: $db, inner: $kept instanceof DebugMonitor ? null : $kept));
    }

    /**
     * Record a connection as watched.
     *
     * @param object $connection The driver or PHP's connection.
     * @param string $prefix     The site's prefix its statements are judged by.
     * @param bool   $session    Whether it keeps the process's session.
     */
    private static function register(object $connection, string $prefix, bool $session): void
    {
        self::$connections ??= new \WeakMap();
        self::$connections[$connection] = ['prefix' => $prefix, 'session' => $session, 'temporary' => [], 'consistent' => false];
    }

    /**
     * What the seal keeps of a connection, or null when it is not watched.
     *
     * @param object $connection The driver or PHP's connection.
     *
     * @return array{prefix: string, session: bool, temporary: array<string, true>, consistent: bool}|null
     */
    private static function state(object $connection): ?array
    {
        return self::$connections !== null && isset(self::$connections[$connection]) ? self::$connections[$connection] : null;
    }

    /**
     * A temporary table made on a connection, or dropped from it: only that connection sees it.
     *
     * @param object $connection The connection.
     * @param string $table      The table, with its prefix.
     * @param bool   $made       Made, or dropped.
     */
    private static function temporary(object $connection, string $table, bool $made): void
    {
        $state = self::state($connection);

        if ($state === null || self::$connections === null) {
            return;
        }

        if ($made) {
            $state['temporary'][$table] = true;
        } else {
            unset($state['temporary'][$table]);
        }

        self::$connections[$connection] = $state;
    }

    /**
     * Whether a statement on a connection may write or lock a table: what the process owns there. The one rule, which
     * the default seal and the seam's seal (ProcessSeam::guard()) read, and no other place names. A connection owns a
     * temporary table made on it (its copy of #__session among them), every table of the run the process is on, and,
     * on the run's own connection while it lays its tables from the shop's, the shop's tables it reads
     * (IsolatedRun::laying()); the seam's connection owns what the seam holds there (ProcessSeam::holding()): its copies
     * while it copies and after, and its own table. A table made among the shop's is no connection's. Build 88: the seal refused a run's own users and
     * session tables, and its drop, and the session row at a process's end.
     *
     * @param object $connection The connection the statement runs on.
     * @param string $table      The table, with its prefix.
     *
     * @return bool
     *
     * @since  2.3.0
     */
    public static function lets(object $connection, string $table): bool
    {
        if (isset(self::state($connection)['temporary'][$table])) {
            return true;
        }

        if (class_exists('IsolatedRun', false)) {
            $run = IsolatedRun::adoption();

            if (($run !== null && str_starts_with($table, $run)) || IsolatedRun::laying($connection)) {
                return true;
            }
        }

        $seam = class_exists('ProcessSeam', false) ? ProcessSeam::holding() : null;

        if ($seam === null || $seam['connection'] !== $connection) {
            return false;
        }

        $prefix = $seam['prefix'];

        return $seam['copying'] || $table === $prefix . 'alfa_process_seam' || isset($seam['temporary'][$table])
            || (str_starts_with($table, $prefix) && isset($seam['tables'][substr($table, \strlen($prefix))]));
    }

    /**
     * The seal's step before each statement of a driver watched: for nothing else to call (DefaultSealWatch). The
     * session's copy first, then the statement judged: refused, by a RuntimeException, when it reaches a table of the
     * shop's the process does not own.
     *
     * @param object $connection The driver, or PHP's connection (DefaultSealMysqli).
     * @param string $sql        The statement, its prefix replaced.
     *
     * @throws \RuntimeException When the seal refuses the statement, or the session cannot be held.
     */
    public static function statement(object $connection, string $sql): void
    {
        $state = self::state($connection);

        if ($state === null) {
            return;
        }

        if ($state['session'] && self::$unseen > 0) {
            self::line(kind: self::LATE, tables: 'after ' . self::$unseen . (self::$unseen === 1 ? ' statement' : ' statements'), sql: $sql);
            self::$unseen = 0;
        }

        self::session(connection: $connection, sql: $sql);

        $refused = null;

        try {
            $trimmed = ltrim($sql);

            // READ COMMITTED for the next statement alone (SET TRANSACTION, with no SESSION or GLOBAL): InnoDB reads the
            // rows that statement's SELECT reads as a consistent read, with no lock (RowSums::take()).
            $now = self::state($connection) ?? $state;
            $consistent = $now['consistent'];
            $now['consistent'] = preg_match('/^SET\s+TRANSACTION\s+ISOLATION\s+LEVEL\s+READ\s+(?:COMMITTED|UNCOMMITTED)\s*;?\s*$/i', $trimmed) === 1;
            self::$connections[$connection] = $now;

            if (preg_match('/^CREATE\s+TEMPORARY\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_$]+)/i', $trimmed, $made) === 1) {
                self::temporary(connection: $connection, table: $made[1], made: true);
            } elseif (preg_match('/^DROP\s+TEMPORARY\s+TABLE\s+(?:IF\s+EXISTS\s+)?(.+)$/is', $trimmed, $dropped) === 1) {
                foreach (preg_split('/\s*,\s*/', trim($dropped[1], " ;\n\t")) ?: [] as $name) {
                    self::temporary(connection: $connection, table: trim($name, '` '), made: false);
                }
            }

            // A statement that neither writes nor locks reaches nothing: most of them, told before any string is read.
            if (preg_match('/^(?:INSERT|REPLACE|UPDATE|DELETE|ALTER|TRUNCATE|DROP|CREATE|RENAME|LOAD|LOCK)\b/i', $trimmed) !== 1
                && preg_match('/\b(?:FOR\s+UPDATE|FOR\s+SHARE|LOCK\s+IN\s+SHARE\s+MODE)\b/i', $trimmed) !== 1) {
                return;
            }

            $outside = array_values(array_filter(
                self::reaches(sql: $sql, prefix: $state['prefix']),
                static fn (string $table): bool => !self::lets(connection: $connection, table: $table),
            ));

            if ($outside !== []) {
                // A locking SELECT reads; an INSERT or a REPLACE into a table of the process's own reads the others, under
                // locks, but at READ COMMITTED with none (a consistent read, which locks nothing).
                $target = self::target($trimmed);
                $readOnly = preg_match('/^SELECT\b/i', $trimmed) === 1 || ($target !== null && !\in_array($target, $outside, true));
                $unlocked = $consistent && $target !== null && !\in_array($target, $outside, true) && preg_match('/\b(?:FOR\s+UPDATE|FOR\s+SHARE|LOCK\s+IN\s+SHARE\s+MODE)\b/i', $trimmed) !== 1;
                $refused = $unlocked ? null : self::refusal(tables: $outside, prefix: $state['prefix'], sql: $sql, readOnly: $readOnly);
            }
        } catch (\Throwable $e) {
            self::failed('a statement could not be read: ' . $e->getMessage());
        }

        if ($refused !== null) {
            throw new \RuntimeException($refused);
        }
    }

    /**
     * The session's step alone, before a statement is judged: on Joomla's own driver, a statement that names #__session
     * finds the process's copy of it, made at the first such statement. The seam's seal takes this step before its own
     * judgement (ProcessSeam), so the copy is there whichever judge reads the statement first; statement() takes it too.
     * Joomla's driver runs a statement of its own while it connects, before it selects its database, and none of them
     * names a table.
     *
     * @param object $connection The driver.
     * @param string $sql        The statement, its prefix replaced.
     *
     * @throws \RuntimeException When the session cannot be held.
     *
     * @since  2.3.0
     */
    public static function session(object $connection, string $sql): void
    {
        $state = self::state($connection);

        if ($state !== null && $state['session'] && $connection instanceof DatabaseDriver
            && preg_match('/(?<![\w$])' . preg_quote($state['prefix'] . 'session', '/') . '(?![\w$])/', $sql) === 1) {
            self::holdSession(db: $connection, prefix: $state['prefix']);
        }
    }

    /**
     * Hold #__session as an empty copy of this process's own, once per driver, at its first statement that names the
     * table: the row Joomla writes for the process's session, and its removal, stay in the process, whenever the session
     * starts. Made on the driver's own connection, past the driver, so the statement it comes before is not touched. A
     * copy that cannot be made is not counted as made: the statement is refused, and the next one that names the table
     * tries again, so no statement reaches the shop's #__session.
     *
     * @param DatabaseDriver $db     The driver.
     * @param string         $prefix The site's prefix.
     *
     * @throws \RuntimeException When the copy cannot be made.
     */
    private static function holdSession(DatabaseDriver $db, string $prefix): void
    {
        $table = $prefix . 'session';

        if (isset(self::state($db)['temporary'][$table])) {
            return;
        }

        $stage = $prefix . 'zdefaultseal_session';
        /** @var \mysqli|\PDO|null $connection Joomla's docblock says a resource: on the site's MySQL a mysqli or a PDO. */
        $connection = $db->getConnection();

        try {
            // A temporary table LIKE a table of the same name: through a stage, as the seam makes its copies.
            // The stage a failed try left goes first.
            foreach (['DROP TEMPORARY TABLE IF EXISTS `' . $stage . '`', 'CREATE TEMPORARY TABLE `' . $stage . '` LIKE `' . $table . '`', 'CREATE TEMPORARY TABLE `' . $table . '` LIKE `' . $stage . '`', 'DROP TEMPORARY TABLE `' . $stage . '`'] as $statement) {
                match (true) {
                    $connection instanceof \mysqli => $connection->query($statement),
                    $connection instanceof \PDO => $connection->exec($statement),
                    default => throw new \RuntimeException('the driver\'s connection is neither mysqli nor PDO'),
                };
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException('DefaultSeal: the process\'s session cannot be held in a copy of ' . $table . ': ' . $e->getMessage(), 0, $e);
        }

        self::temporary(connection: $db, table: $table, made: true);
    }

    /**
     * The tables a statement writes or locks rows of, by name with the prefix, a name inside a string aside.
     *
     * A statement that writes (INSERT, REPLACE, UPDATE, DELETE) reaches every table it names: the one it writes, and
     * every one it reads, which it reads under locks (InnoDB at REPEATABLE READ, MySQL's and MariaDB's default, sets
     * shared next-key locks on the rows an INSERT ... SELECT, a REPLACE ... SELECT or an UPDATE or a DELETE with a
     * subquery reads, held to the end of the transaction). A statement that changes or locks a table reaches every one
     * it names (ALTER, TRUNCATE, DROP, CREATE, RENAME, LOAD, LOCK), and so does a SELECT that locks the rows it reads
     * (FOR UPDATE, FOR SHARE, LOCK IN SHARE MODE). A temporary table made LIKE another or dropped is none; one made
     * from a SELECT reaches what that SELECT reads. Every other statement reaches none. The one definition: the seal
     * (ProcessSeam::reaches()) and the record read it.
     *
     * @param string $sql    The statement, its prefix replaced.
     * @param string $prefix The site's table prefix.
     *
     * @return list<string>
     */
    public static function reaches(string $sql, string $prefix): array
    {
        // The strings out first: a name inside one is a value, not a table. Should the pattern give up on a statement,
        // the statement is read whole: a name in a string may then be refused, a table is never missed.
        $sql = ltrim(preg_replace('/\'(?:[^\'\\\\]++|\\\\.|\'\')*+\'|"(?:[^"\\\\]++|\\\\.|"")*+"/s', "''", $sql) ?? $sql);
        $named = static fn (string $part): array => preg_match_all('/(?<![\w$])' . preg_quote($prefix, '/') . '[A-Za-z0-9_$]+/', $part, $found) > 0
            ? array_values(array_unique($found[0]))
            : [];

        if (preg_match('/^(?:CREATE|DROP)\s+TEMPORARY\b/i', $sql) === 1) {
            return preg_match('/\bSELECT\b(.*)$/is', $sql, $read) === 1 ? $named($read[1]) : [];
        }

        if (preg_match('/^(?:INSERT|REPLACE|UPDATE|DELETE|ALTER|TRUNCATE|DROP|CREATE|RENAME|LOAD|LOCK)\b/i', $sql) === 1
            || preg_match('/\b(?:FOR\s+UPDATE|FOR\s+SHARE|LOCK\s+IN\s+SHARE\s+MODE)\b/i', $sql) === 1) {
            return $named($sql);
        }

        return [];
    }

    /**
     * A refusal: its line in the suite's record (what it is, the tables as #__ names them, the process's script and the
     * statement's first 160 characters), and its sentence, which the refused statement throws.
     *
     * @param list<string> $tables   The tables refused, with the site's prefix.
     * @param string       $prefix   The site's prefix.
     * @param string       $sql      The statement.
     * @param bool         $readOnly Whether the statement writes a table of the process's own and only reads these.
     */
    private static function refusal(array $tables, string $prefix, string $sql, bool $readOnly): string
    {
        $names = implode(', ', array_map(static fn (string $table): string => '#__' . substr($table, \strlen($prefix)), $tables));
        $kind = $readOnly ? self::LOCKED_READ : self::WRITE;
        self::line(kind: $kind, tables: $names, sql: $sql);
        $sentence = 'a statement the default seal refused, before it ran (' . $kind . ' ' . $names . '): no process of a suite writes or locks'
            . ' the shop\'s tables; it works on a run of its own tables (IsolatedRun) or in the seam\'s copies (ProcessSeam): '
            . mb_substr((string) preg_replace('/\s+/', ' ', trim($sql)), 0, 160);
        self::$refusals[] = $sentence;

        return $sentence;
    }

    /**
     * Every statement the default seal refused in this process, as each threw it, whether or not the code that ran it
     * caught it (the product turns a failed tidy-up into a warning: build 95, a currency's delete over REST). A process
     * of a suite says them in its answer (ApiCallWorker), and the seam counts them (ProcessSeam::refusedIn()).
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    public static function refusals(): array
    {
        return self::$refusals;
    }

    /**
     * The table an INSERT or a REPLACE writes, by name as the statement has it; null for any other statement.
     *
     * @param string $sql The statement, its prefix replaced.
     */
    private static function target(string $sql): ?string
    {
        return preg_match('/^(?:INSERT|REPLACE)\s+(?:(?:LOW_PRIORITY|DELAYED|HIGH_PRIORITY|IGNORE)\s+)*(?:INTO\s+)?`?([A-Za-z0-9_$]+)/i', $sql, $found) === 1
            ? $found[1]
            : null;
    }

    /**
     * Write one line of the suite's record, where the runner names one (refusal(), LATE); a line the process wrote
     * before is not written again.
     *
     * @param string $kind   What it is.
     * @param string $tables The tables, or what stands for them.
     * @param string $sql    The statement.
     */
    private static function line(string $kind, string $tables, string $sql): void
    {
        $record = getenv(self::RECORD);

        if (!\is_string($record) || $record === '') {
            return;
        }

        $script = basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? $_SERVER['argv'][0] ?? 'php'));
        $line = $kind . "\t" . $tables . "\t" . $script . "\t" . mb_substr((string) preg_replace('/\s+/', ' ', trim($sql)), 0, 160);

        if (isset(self::$written[$line])) {
            return;
        }

        self::$written[$line] = true;

        if (@file_put_contents($record, $line . "\n", FILE_APPEND | LOCK_EX) === false) {
            self::failed('the record ' . $record . ' cannot be written');
        }
    }

    /**
     * What the runner prints of a suite's record, one line for each statement the seal refused however many of the
     * suite's processes ran it: what it is, the tables, in how many processes and which scripts, and its first 160
     * characters. Nothing when the record is empty or not there.
     *
     * @param string $record The record file.
     *
     * @return list<string>
     */
    public static function lines(string $record): array
    {
        $seen = [];

        foreach (is_file($record) ? (file($record, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [] as $line) {
            $parts = explode("\t", $line, 4);

            if (\count($parts) !== 4) {
                continue;
            }

            [$kind, $tables, $script, $sql] = $parts;
            $key = $kind . "\t" . $tables . "\t" . $sql;
            $seen[$key] ??= ['kind' => $kind, 'tables' => $tables, 'sql' => $sql, 'processes' => 0, 'scripts' => []];
            $seen[$key]['processes']++;
            $seen[$key]['scripts'][$script] = true;
        }

        return array_values(array_map(
            static fn (array $one): string => $one['kind'] . ' ' . $one['tables'] . ' (' . $one['processes'] . ($one['processes'] === 1 ? ' process: ' : ' processes: ')
                . implode(', ', array_keys($one['scripts'])) . '): ' . $one['sql'],
            $seen,
        ));
    }

    /** A failure of the seal's own reading or record, said once on the error output. */
    private static function failed(string $why): void
    {
        if (!self::$said) {
            self::$said = true;
            fwrite(STDERR, 'DefaultSeal: ' . $why . "\n");
        }
    }
}

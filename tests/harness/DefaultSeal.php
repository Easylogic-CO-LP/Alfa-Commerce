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
 * table prefix as the configuration names it at that moment, before a run takes the prefix of its own. At the driver's
 * first statement the watch holds #__session as an empty copy of the process's own, so the row Joomla writes for the
 * process's session, and its removal, stay in the process. A statement that writes or locks rows (reaches()) of a table
 * of the site's prefix the process does not own is refused before it runs, and named: what it is (a write, or a locked
 * read: a locking SELECT, or a write into a table of the process's own that reads the shop's), the tables, the
 * process's script and the statement's first 160 characters, on the error output and, where the runner names one
 * (RECORD), in the suite's record, which the runner prints under the suite's line (SEAL). A process owns a temporary
 * table it made, the session's copy, and what ProcessSeam::lets() names (the seam's copies, the tables it made, its own
 * table, a run's tables, the session row). ProcessSeam's own seal ends with unseal(); this one does not end.
 *
 * What it does not see: a run's own driver (a run's statements never name the site's prefix but by its guard's leave,
 * IsolatedRun), a driver made apart from Joomla's container (BackgroundTables::second()), a connection of PHP's own, the
 * statements of a driver whose monitor a suite replaced for a while (ProcessSeam::monitored(), unsealed), and the
 * statements the site's driver ran before the watch came (said first, LATE).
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

    /** @var array<string, true> The temporary tables this process made, by name. */
    private static array $temporary = [];

    /** @var array<string, true> The lines this process wrote to the record already. */
    private static array $written = [];

    /** @var array<int, true> The drivers watched, by object id. */
    private static array $watched = [];

    /** @var array<int, true> The drivers whose #__session this process holds a copy of, by object id. */
    private static array $sessions = [];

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
                        self::watch($made);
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
            self::watch($made);
        }
    }

    /** The object a resource of the container made already, if any. */
    private static function made(ContainerResource $resource): mixed
    {
        return (new \ReflectionProperty(ContainerResource::class, 'instance'))->getValue($resource);
    }

    /**
     * Watch a driver of the site's MySQL: the monitor it has keeps every statement the seal lets run, after the seal's
     * step; Joomla's debug monitor, which keeps every statement of a long suite in memory, goes (DebugMonitorOff).
     *
     * @param DatabaseDriver $db The driver.
     */
    public static function watch(DatabaseDriver $db): void
    {
        // The site's driver alone: a run's own driver names its prefix, and its guard is the run's (IsolatedRun).
        if (isset(self::$watched[spl_object_id($db)]) || self::$prefix === '' || $db->getPrefix() !== self::$prefix || $db->getServerType() !== 'mysql') {
            return;
        }

        self::$watched[spl_object_id($db)] = true;
        self::$unseen = (int) $db->getCount();
        $kept = $db->getMonitor();
        // Its own file, loaded only here: this one loads where Joomla's classes do not (the runner, SuiteRun).
        require_once __DIR__ . '/DefaultSealWatch.php';
        $db->setMonitor(new DefaultSealWatch(db: $db, inner: $kept instanceof DebugMonitor ? null : $kept));
    }

    /**
     * The seal's step before each statement of a driver watched: for nothing else to call (DefaultSealWatch). The
     * session's copy first, then the statement judged: refused, by a RuntimeException, when it reaches a table of the
     * shop's the process does not own.
     *
     * @param DatabaseDriver $db  The driver.
     * @param string         $sql The statement, its prefix replaced.
     *
     * @throws \RuntimeException When the seal refuses the statement, or the session cannot be held.
     */
    public static function statement(DatabaseDriver $db, string $sql): void
    {
        if (self::$unseen > 0) {
            self::line(kind: self::LATE, tables: 'after ' . self::$unseen . (self::$unseen === 1 ? ' statement' : ' statements'), sql: $sql);
            self::$unseen = 0;
        }

        self::holdSession(db: $db);
        $refused = null;

        try {
            $trimmed = ltrim($sql);

            if (preg_match('/^CREATE\s+TEMPORARY\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_$]+)/i', $trimmed, $made) === 1) {
                self::$temporary[$made[1]] = true;
            }

            // A statement that neither writes nor locks reaches nothing: most of them, told before any string is read.
            if (preg_match('/^(?:INSERT|REPLACE|UPDATE|DELETE|ALTER|TRUNCATE|DROP|CREATE|RENAME|LOAD|LOCK)\b/i', $trimmed) !== 1
                && preg_match('/\b(?:FOR\s+UPDATE|FOR\s+SHARE|LOCK\s+IN\s+SHARE\s+MODE)\b/i', $trimmed) !== 1) {
                return;
            }

            $outside = array_values(array_filter(
                self::reaches(sql: $sql, prefix: self::$prefix),
                static fn (string $table): bool => !isset(self::$temporary[$table]) && !(class_exists('ProcessSeam', false) && ProcessSeam::lets($table)),
            ));

            if ($outside !== []) {
                // A locking SELECT reads; an INSERT or a REPLACE into a table of the process's own reads the others.
                $target = self::target($trimmed);
                $readOnly = preg_match('/^SELECT\b/i', $trimmed) === 1 || ($target !== null && !\in_array($target, $outside, true));
                $refused = self::refusal(tables: $outside, sql: $sql, readOnly: $readOnly);
            }
        } catch (\Throwable $e) {
            self::failed('a statement could not be read: ' . $e->getMessage());
        }

        if ($refused !== null) {
            throw new \RuntimeException($refused);
        }
    }

    /**
     * Hold #__session as an empty copy of this process's own, once per driver, at its first statement: the row Joomla
     * writes for the process's session, and its removal, stay in the process, whenever the session starts. Made on the
     * driver's own connection, past the driver, so the statement it comes before is not touched.
     *
     * @param DatabaseDriver $db The driver.
     *
     * @throws \RuntimeException When the copy cannot be made.
     */
    private static function holdSession(DatabaseDriver $db): void
    {
        if (isset(self::$sessions[spl_object_id($db)])) {
            return;
        }

        self::$sessions[spl_object_id($db)] = true;
        $table = self::$prefix . 'session';
        $stage = self::$prefix . 'zdefaultseal_session';
        /** @var \mysqli|\PDO|null $connection Joomla's docblock says a resource: on the site's MySQL a mysqli or a PDO. */
        $connection = $db->getConnection();

        try {
            // A temporary table LIKE a table of the same name: through a stage, as the seam makes its copies.
            foreach (['CREATE TEMPORARY TABLE `' . $stage . '` LIKE `' . $table . '`', 'CREATE TEMPORARY TABLE `' . $table . '` LIKE `' . $stage . '`', 'DROP TEMPORARY TABLE `' . $stage . '`'] as $statement) {
                match (true) {
                    $connection instanceof \mysqli => $connection->query($statement),
                    $connection instanceof \PDO => $connection->exec($statement),
                    default => throw new \RuntimeException('the driver\'s connection is neither mysqli nor PDO'),
                };
            }
        } catch (\Throwable $e) {
            throw new \RuntimeException('DefaultSeal: the process\'s session cannot be held in a copy of ' . $table . ': ' . $e->getMessage(), 0, $e);
        }

        self::$temporary[$table] = true;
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
     * @param string       $sql      The statement.
     * @param bool         $readOnly Whether the statement writes a table of the process's own and only reads these.
     */
    private static function refusal(array $tables, string $sql, bool $readOnly): string
    {
        $names = implode(', ', array_map(static fn (string $table): string => '#__' . substr($table, \strlen(self::$prefix)), $tables));
        $kind = $readOnly ? self::LOCKED_READ : self::WRITE;
        self::line(kind: $kind, tables: $names, sql: $sql);

        return 'a statement the default seal refused, before it ran (' . $kind . ' ' . $names . '): no process of a suite writes or locks'
            . ' the shop\'s tables; it works on a run of its own tables (IsolatedRun) or in the seam\'s copies (ProcessSeam): '
            . mb_substr((string) preg_replace('/\s+/', ' ', trim($sql)), 0, 160);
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

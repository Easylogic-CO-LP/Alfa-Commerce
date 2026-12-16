<?php

/**
 * NO PROCESS OF A SUITE WRITES OR LOCKS A TABLE OF THE SHOP'S: THE DEFAULT SEAL REFUSES THE STATEMENT BEFORE IT RUNS.
 *
 * tests/harness/DefaultSeal.php, attached by SuiteStart (SuiteRun) and begun at the latest by the harness's first step
 * on the database, watches the site's database driver from when Joomla's container makes it. At the driver's first
 * statement it holds #__session as the process's own empty copy. A statement that writes or locks rows of a table of
 * the site's prefix the process does not own is refused before it runs, its sentence thrown and its line in the
 * suite's record, which the runner prints (SEAL).
 *
 *   [DS1] ★ refused before it ran, each once in the record: a write as a write, a locking SELECT and a write into a
 *         table of the process's own that reads one of
 *         the shop's as locked reads; a SELECT, a temporary table of the process's own and a name inside a string run;
 *         the session row is written and removed in the process's own copy, the shop's #__session holding none of it
 *   [DS2] ★ SuiteStart attaches the seal at the first class Joomla's own loaders do not know (the component's first),
 *         and the harness's first step on the database (DefaultSeal::begin(), from ProcessSeam::engage(),
 *         IsolatedRun::start()) where none came yet
 *   [DS3] ★ the seal is on whether or not the runner names a record: a process with none is watched, and refused alike
 *   [DS4] ★ a table the seam holds a copy of, and the seam's own copying, run; a table it does not hold is refused; the
 *         seam's seal ended (ProcessSeam::unseal()), the default seal still refuses it
 *   [DS5] the runner's lines: one per statement however many processes ran it, with how many and which scripts
 *   [DS6] ★ the watch takes Joomla's debug monitor away, which keeps every statement of a long suite in memory
 *   [DS7] ★ where the site's driver ran statements before the watch came (Joomla made it before the first class its
 *         own loaders do not know), the record says so first: how many, and the first statement it saw
 *   [DS8] ★ a run's own tables are not the seal's: on a run (IsolatedRun) a write to the run's table runs
 *   [DS9]  ★ every file of the harness and of the suites opens a connection to MySQL by the one way in alone: a Joomla
 *         driver through DefaultSeal::watched(), one of PHP's own through DefaultSeal::mysqli() (a driver of SQLite in
 *         memory is no connection to the site's database); a file that opens one any other way is named with its line
 *   [DS11] ★ Joomla's driver, watched before it connects: its connection's own statement, run before it selects the
 *         site's database, holds nothing; the session's copy is made at the first statement that names #__session, and
 *         one that cannot be made is not counted as made (build 90: the copy made at the first statement failed with "No
 *         database selected", left the driver connected to no database, and 76 suites stopped on it)
 *   [DS12] ★ a connection's next statement at READ COMMITTED (SET TRANSACTION, as RowSums keeps a table's rows): its
 *         INSERT ... SELECT into a table of its own reads the shop's without locks and runs; the statement after it,
 *         a locking SELECT and a write are refused as ever (build 90: the seam's and ShopChanges' snapshots of the shop's
 *         tables, an INSERT ... SELECT under shared locks, were refused, and held-orders and DS4 stopped on it)
 *   [DS10] ★ every connection the process opens to the site's database comes in by one way and is watched as Joomla's
 *         own (DefaultSeal::watched(), DefaultSeal::mysqli()): on a second connection and on one of PHP's own a write
 *         and a locking read of a table of the shop's are refused, a read runs; a temporary table is its connection's
 *         own, and another connection's statement on that name is refused (build 88: rows planted in the shop's tables
 *         on a second connection, which nothing saw)
 *
 * The statements change no row: each names a row no table holds, or WHERE 1 = 0; the temporary table and the session's
 * copy are the process's own. The seam's copies (DS4) and the run (DS8) are made and dropped in the process, their
 * folders removed at its end. Writes only in a folder of its own in the system's temporary folder, removed at the end.
 *
 *   php tests/setup/default-seal-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/default-seal-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

$options = [];

foreach (\array_slice($argv, 1) as $argument) {
    [$name, $value] = explode('=', $argument, 2) + [1 => ''];
    $options[$name] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');

if (!is_file($docroot . '/administrator/includes/defines.php')) {
    fwrite(STDERR, "Run with joomla=<docroot>: the site's Joomla and its database are read.\n");
    exit(2);
}

// ── the process a suite would be: Joomla booted on the site's configuration, its statements, what it saw ─────────
// A docroot with no configuration (the harness's, in the repository) boots on one in memory, its MySQL on a port no
// one listens on: the watch is attached and asked, no statement runs.
if (isset($options['child'])) {
    \define('_JEXEC', 1);
    \define('JPATH_BASE', $docroot . '/administrator');
    $site = is_file($docroot . '/configuration.php');
    require $docroot . '/administrator/includes/defines.php';

    if ($site) {
        require JPATH_BASE . '/includes/framework.php';
    } else {
        \define('JDEBUG', false);
        require JPATH_LIBRARIES . '/bootstrap.php';
        class_alias((new class () {
            public $dbtype = 'mysqli';
            public $host = '127.0.0.1:1';
            public $user = 'none';
            public $password = '';
            public $db = 'none';
            public $dbprefix = 'x_';
            public $secret = 'default-seal-suite';
        })::class, 'JConfig');

        // The configuration the container holds is set, not only JConfig's: the container reads no JConfig here.
        foreach (['dbtype' => 'mysqli', 'host' => '127.0.0.1:1', 'user' => 'none', 'password' => '', 'db' => 'none', 'dbprefix' => 'x_'] as $name => $value) {
            \Joomla\CMS\Factory::getContainer()->get('config')->set($name, $value);
        }
    }

    $db = \Joomla\CMS\Factory::getContainer()->get('DatabaseDriver');
    $db->createQuery();
    $unwatched = $db->getMonitor() instanceof DefaultSealWatch;
    $onSite = $site && $db->getServerType() === 'mysql';

    // [DS11] Joomla's driver watched before it connects, as in a suite: its connection runs a statement of its own
    // (the session's SQL mode) before it selects the site's database. On a site it connects for real; on the harness's
    // docroot, whose driver never connects, the seal's step is asked with that statement, then with one naming
    // #__session twice (a copy that cannot be made is not counted as made).
    // [DS12] A connection's next statement at READ COMMITTED (SET TRANSACTION): its INSERT ... SELECT into a table of
    // its own reads the shop's as a consistent read, with no lock. On a driver never connected: the seal's step alone.
    if (isset($options['consistent'])) {
        require_once \dirname(__DIR__) . '/harness/DefaultSeal.php';
        $reader = DefaultSeal::watched(new \Joomla\Database\Mysqli\MysqliDriver(['host' => '127.0.0.1', 'user' => 'none', 'password' => '', 'database' => 'none', 'prefix' => $db->getPrefix()]));
        $step = static function (string $sql) use ($reader): string {
            try {
                DefaultSeal::statement(connection: $reader, sql: $sql);

                return 'ran';
            } catch (\Throwable $e) {
                return str_starts_with($e->getMessage(), 'a statement the default seal refused, before it ran') ? 'refused' : 'failed: ' . $e->getMessage();
            }
        };
        $p = $db->getPrefix();
        $kept = 'INSERT INTO `zrowsums00000000_1` (`extension_id`) SELECT `extension_id` FROM `' . $p . 'extensions`';
        $committed = 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED';
        echo json_encode([
            'kept' => $step($kept),
            'kept at read committed' => [$step($committed), $step($kept)],
            'the next statement alone' => [$step($committed), $step('SELECT 1'), $step($kept)],
            'a locking read at read committed' => [$step($committed), $step('SELECT `id` FROM `' . $p . 'users` WHERE 1 = 0 FOR UPDATE')],
            'a write at read committed' => [$step($committed), $step('UPDATE `' . $p . 'users` SET `name` = `name` WHERE 1 = 0')],
        ]) . "\n";
        exit(0);
    }

    if (isset($options['connect'])) {
        require_once \dirname(__DIR__) . '/harness/DefaultSeal.php';
        DefaultSeal::begin();
        $step = static function (string $sql) use ($db): string {
            try {
                DefaultSeal::statement(connection: $db, sql: $sql);

                return 'ran';
            } catch (\Throwable $e) {
                return str_starts_with($e->getMessage(), 'DefaultSeal: the process\'s session cannot be held') ? 'session not held' : 'failed: ' . $e->getMessage();
            }
        };

        if ($onSite) {
            try {
                $connected = [(string) $db->setQuery('SELECT DATABASE()')->loadResult() !== '', 'ran'];
            } catch (\Throwable $e) {
                $connected = [false, 'failed: ' . mb_substr($e->getMessage(), 0, 160)];
            }

            $said = ['connected' => $connected, 'session' => (static function () use ($db): string {
                try {
                    $db->setQuery('SELECT COUNT(*) FROM `#__session`')->loadResult();

                    return 'ran';
                } catch (\Throwable $e) {
                    return 'failed: ' . mb_substr($e->getMessage(), 0, 160);
                }
            })(), 'held' => DefaultSeal::lets(connection: $db, table: $db->getPrefix() . 'session')];
        } else {
            $said = [
                'connecting' => $step('SELECT @@SESSION.sql_mode;'),
                'session' => [$step('SELECT * FROM `x_session`'), $step('DELETE FROM `x_session` WHERE 1 = 0')],
                'held' => DefaultSeal::lets(connection: $db, table: 'x_session'),
            ];
        }

        echo json_encode($said) . "\n";
        exit(0);
    }

    // [DS7] a statement before the seal's watch came: no class Joomla's own loaders do not know was asked yet.
    if ($onSite) {
        $db->setQuery('SELECT 2')->execute();
    }

    if (isset($options['begin'])) {
        // The harness's first step on the database, where no class Joomla's loaders do not know came yet.
        require_once \dirname(__DIR__) . '/harness/DefaultSeal.php';
        DefaultSeal::begin();
    } else {
        // What a suite loads soon: a class of the component's, which Joomla's own loaders do not know (none here).
        class_exists('Alfa\\Component\\Alfa\\Administrator\\Helper\\DefaultSealSuiteNoSuchClass');
    }

    $said = ['before' => $unwatched, 'watched' => $db->getMonitor() instanceof DefaultSealWatch, 'site' => $onSite, 'ran' => []];
    // Each statement run, refused by the seal before it ran, or failed (run, and the server refused it).
    $tried = static function (string $sql) use ($db): string {
        try {
            $db->setQuery($sql)->execute();

            return 'ran';
        } catch (\Throwable $e) {
            return str_starts_with($e->getMessage(), 'a statement the default seal refused, before it ran') ? 'refused' : 'failed: ' . $e->getMessage();
        }
    };

    if ($onSite && isset($options['run'])) {
        // [DS8] On a run of its own tables: the run's driver is Joomla's from here.
        require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
        $isolated = IsolatedRun::start(docroot: $docroot, installed: true, word: 'zdseal', settings: []);
        $isolated->componentTables(installSql: JPATH_ADMINISTRATOR . '/components/com_alfa/sql/install.mysql.utf8.sql', tables: ['alfa_meta']);
        $said['run'] = (static function () use ($isolated): string {
            try {
                $isolated->db->setQuery("INSERT INTO `#__alfa_meta` (`name`, `value`) VALUES ('default_seal_run', '1')")->execute();

                return 'ran';
            } catch (\Throwable $e) {
                return str_starts_with($e->getMessage(), 'a statement the default seal refused, before it ran') ? 'refused' : 'failed: ' . $e->getMessage();
            }
        })();
    } elseif ($onSite && isset($options['door'])) {
        // [DS10] Connections of the process's own, through the one way in: a Joomla driver and one of PHP's own.
        $config = \Joomla\CMS\Factory::getContainer()->get('config');
        $p = $db->getPrefix();
        $second = DefaultSeal::watched((new \Joomla\Database\DatabaseFactory())->getDriver((string) $config->get('dbtype'), [
            'host' => $config->get('host'), 'user' => $config->get('user'), 'password' => $config->get('password'), 'database' => $config->get('db'), 'prefix' => $p,
        ]));
        $on = static function (object $connection, string $sql): string {
            try {
                $connection instanceof \mysqli ? $connection->query($sql) : $connection->setQuery($sql)->execute();

                return 'ran';
            } catch (\Throwable $e) {
                return str_starts_with($e->getMessage(), 'a statement the default seal refused, before it ran') ? 'refused' : 'failed: ' . $e->getMessage();
            }
        };
        // A temporary table named as a table of the shop's (#__viewlevels), made through a stage as the seal makes its
        // session copy: on the connection that made it the name is its own, on the other the shop's.
        $stage = '`' . $p . 'zdefaultseal_' . bin2hex(random_bytes(4)) . '`';
        $said['door'] = [
            'second write' => $on($second, 'UPDATE `#__users` SET `name` = `name` WHERE 1 = 0'),
            'second lock' => $on($second, 'SELECT `id` FROM `#__users` WHERE 1 = 0 FOR UPDATE'),
            'second read' => $on($second, 'SELECT COUNT(*) FROM `#__users`'),
            'temporary' => $on($db, 'CREATE TEMPORARY TABLE ' . $stage . ' LIKE `#__viewlevels`') === 'ran'
                && $on($db, 'CREATE TEMPORARY TABLE `#__viewlevels` LIKE ' . $stage) === 'ran' ? 'ran' : 'not made',
            'its own' => $on($db, 'UPDATE `#__viewlevels` SET `title` = `title` WHERE 1 = 0'),
            'from another' => $on($second, 'UPDATE `#__viewlevels` SET `title` = `title` WHERE 1 = 0'),
        ];
        $on($db, 'DROP TEMPORARY TABLE IF EXISTS `#__viewlevels`, ' . $stage);

        try {
            $raw = DefaultSeal::mysqli(host: (string) $config->get('host'), user: (string) $config->get('user'), password: (string) $config->get('password'), database: (string) $config->get('db'), prefix: $p);
            $said['door'] += [
                'raw write' => $on($raw, 'UPDATE `' . $p . 'users` SET `name` = `name` WHERE 1 = 0'),
                'raw read' => $on($raw, 'SELECT COUNT(*) FROM `' . $p . 'users`'),
            ];
            $raw->close();
        } catch (\Throwable $e) {
            $said['door']['raw'] = 'no connection of PHP\'s own: ' . $e::class;
        }
    } elseif ($onSite && isset($options['seam'])) {
        // [DS4] The seam's copies, its seal, and its seal ended.
        require_once \dirname(__DIR__) . '/harness/ProcessSeam.php';

        try {
            ProcessSeam::engage($db, 'languages');
            $said['seam'] = [
                'held' => $tried('UPDATE `#__languages` SET `title` = `title` WHERE 1 = 0'),
                'not held' => $tried('UPDATE `#__viewlevels` SET `title` = `title` WHERE 1 = 0'),
            ];
            ProcessSeam::seal();
            ProcessSeam::unseal();
            $said['seam']['after unseal'] = $tried('UPDATE `#__viewlevels` SET `title` = `title` WHERE 1 = 0');
        } catch (\Throwable $e) {
            $said['seam'] = 'the seam could not be engaged here: ' . $e->getMessage();
        }
    } elseif ($onSite) {
        $run = bin2hex(random_bytes(4));
        $session = 'alfa-default-seal-' . $run;
        $temporary = '`#__zdefaultseal_' . $run . '`';
        $said['ran'] = [
            'select' => $tried('SELECT 1'),
            'session row' => $tried('INSERT INTO `#__session` (`session_id`, `client_id`, `guest`, `time`, `userid`, `username`) VALUES (' . $db->quote($session) . ", 0, 1, 0, 0, '')"),
        ];
        // The shop's #__session, read on a connection of its own: no row of the process's session there.
        require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
        $shop = BackgroundTables::second();
        $said['shop session'] = (int) $shop->setQuery('SELECT COUNT(*) FROM `#__session` WHERE `session_id` = ' . $shop->quote($session))->loadResult();
        $said['ran'] += [
            'session removed' => $tried('DELETE FROM `#__session` WHERE `session_id` = ' . $db->quote($session)),
            'write' => $tried("UPDATE `#__users` SET `name` = `name` WHERE `name` = '#__session' AND 1 = 0"),
            'lock' => $tried('SELECT `id` FROM `#__users` WHERE 1 = 0 FOR UPDATE'),
            'temporary' => $tried('CREATE TEMPORARY TABLE ' . $temporary . ' (`id` INT NOT NULL)'),
            'own' => $tried('INSERT INTO ' . $temporary . ' (`id`) VALUES (1)'),
            'read' => $tried('INSERT INTO ' . $temporary . ' (`id`) SELECT `id` FROM `#__users` WHERE 1 = 0'),
            'string' => $tried("SELECT '#__users'"),
            'dropped' => $tried('DROP TEMPORARY TABLE ' . $temporary),
            'again' => $tried("UPDATE `#__users` SET `name` = `name` WHERE `name` = '#__session' AND 1 = 0"),
        ];
    }

    // [DS6] a driver of the site's kind with Joomla's debug monitor, never connected; where the watch is SuiteRun's.
    if (class_exists('DefaultSeal', false)) {
        // The site's prefix, as the watch takes a driver of the site's alone.
        $debugged = DefaultSeal::watched(new \Joomla\Database\Mysqli\MysqliDriver(['host' => '127.0.0.1', 'user' => 'none', 'password' => '', 'database' => 'none', 'prefix' => $db->getPrefix(), 'monitor' => new \Joomla\Database\Monitor\DebugMonitor()]));
        $watch = $debugged->getMonitor();
        $said['debug'] = [$watch instanceof DefaultSealWatch, $watch instanceof DefaultSealWatch ? $watch->inner : 'no watch'];
    }

    echo json_encode($said) . "\n";
    exit(0);
}

require_once \dirname(__DIR__) . '/harness/SuiteRun.php';

$pass = 0;
$fail = 0;
$skip = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};
$first = static fn (string $output): mixed => json_decode(trim((string) strtok($output, "\n")), true) ?? substr(trim($output), 0, 400);

echo "No process of a suite writes or locks a table of the shop's: the default seal refuses it before it runs\n" . str_repeat('=', 70) . "\n";

$root = sys_get_temp_dir() . '/alfa-default-seal-suite-' . bin2hex(random_bytes(3));
mkdir($root, 0700);
ProcessEnd::folder($root);
$script = basename(__FILE__);

// ── DS1, DS2, DS6, DS7 ──────────────────────────────────────────────────────
echo "DS1, DS2, DS6 and DS7 a process the runner starts\n";
$run = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1'], cwd: $root, timeout: 120);
$said = $first($run['output']);

if (!\is_array($said) || !isset($said['watched'])) {
    $fail++;
    echo '  FAIL the process did not answer: ' . json_encode($said, JSON_UNESCAPED_SLASHES) . "\n";
    echo "\ndefault seal: {$pass} passed, {$fail} failed, {$skip} skipped\n";
    exit(1);
}

$onSite = ($said['site'] ?? false) === true;
$check('[DS2] ★ SuiteStart attaches the seal at the first class Joomla\'s own loaders do not know: Joomla\'s driver of the site watched from then', [$said['before'] ?? null, $said['watched']], [false, true]);
$begun = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1', 'begin=1'], cwd: $root, timeout: 120);
$check('[DS2] ★ where none came yet, the harness\'s first step on the database begins it (DefaultSeal::begin())', $first($begun['output'])['watched'] ?? null, true);
$check('[DS6] ★ the watch takes Joomla\'s debug monitor away', $said['debug'] ?? null, [true, null]);

if (!$onSite) {
    $skip += 2;
    echo "  skip [DS1], [DS7] the statements: no site's MySQL here (its configuration.php), run the installed copy\n";
} else {
    $check('[DS1] ★ refused before it ran: the write (which would have failed had it run), the locking SELECT, the write into a table of its own that reads the shop\'s; the rest ran, the session row in the process\'s own copy', [$said['ran'] ?? null, $said['shop session'] ?? null], [[
        'select' => 'ran', 'session row' => 'ran', 'session removed' => 'ran', 'write' => 'refused', 'lock' => 'refused', 'temporary' => 'ran',
        'own' => 'ran', 'read' => 'refused', 'string' => 'ran', 'dropped' => 'ran', 'again' => 'refused',
    ], 0]);
    // How many statements came before the watch is the site's (Joomla's own on connecting, then the arm's one): said, not
    // counted here.
    $kinds = array_map(static fn (string $line): string => (string) preg_replace('/^seal began late after \d+ statements?/', 'seal began late after N statements', strstr($line, '): ', true) . ')'), $run['sealed']);
    $check('[DS1] ★ each refusal once in the record, by kind, table and process; [DS7] first, where the watch came late, how many statements it could not see', $kinds, [
        'seal began late after N statements (1 process: ' . $script . ')',
        'write #__users (1 process: ' . $script . ')',
        'locked read #__users (1 process: ' . $script . ')',
        'locked read #__users (1 process: ' . $script . ')',
    ]);
    $check('[DS1] each with the statement\'s first 160 characters, the site\'s prefix in it; [DS7] the first statement the watch saw', array_map(
        static fn (string $line): bool => preg_match('/\): (SELECT 1$|UPDATE `\w+users` SET|SELECT `id` FROM `\w+users` WHERE 1 = 0 FOR UPDATE|INSERT INTO `\w+zdefaultseal_\w+` \(`id`\) SELECT)/', $line) === 1,
        $run['sealed'],
    ), [true, true, true, true]);
}

// ── DS3 ─────────────────────────────────────────────────────────────────────
echo "DS3 the same script with no record named\n";
// This process's environment but the record: the seal is on all the same.
$environment = getenv();
unset($environment[DefaultSeal::RECORD]);
$process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $environment);
$plain = \is_resource($process) ? (string) stream_get_contents($pipes[1]) : '';

if (\is_resource($process)) {
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
}

$plainSaid = $first($plain);
$check('[DS3] ★ with no record named, the watch is on, and on a site the write is refused alike', [
    \is_array($plainSaid) ? ($plainSaid['watched'] ?? null) : $plainSaid,
    $onSite ? ($plainSaid['ran']['write'] ?? null) : 'refused',
], [true, 'refused']);

// ── DS4 ─────────────────────────────────────────────────────────────────────
echo "DS4 the seam's copies\n";
$seamSaid = $onSite ? $first(SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1', 'seam=1'], cwd: $root, timeout: 300)['output']) : null;

if (!$onSite) {
    $skip++;
    echo "  skip [DS4]: no site's MySQL here (its configuration.php), run the installed copy\n";
} else {
    $check('[DS4] ★ the copy held runs, a table not held is refused, and still once the seam\'s seal ended', \is_array($seamSaid) ? ($seamSaid['seam'] ?? null) : $seamSaid, [
        'held' => 'ran', 'not held' => 'refused', 'after unseal' => 'refused',
    ]);
}

// ── DS8 ─────────────────────────────────────────────────────────────────────
echo "DS8 a run's own tables\n";
$runSaid = $onSite ? $first(SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1', 'run=1'], cwd: $root, timeout: 300)['output']) : null;

if (!$onSite) {
    $skip++;
    echo "  skip [DS8]: no site's MySQL here (its configuration.php), run the installed copy\n";
} else {
    $check('[DS8] ★ on a run, a write to the run\'s own table runs', \is_array($runSaid) ? ($runSaid['run'] ?? null) : $runSaid, 'ran');
}

// ── DS9 ─────────────────────────────────────────────────────────────────────
echo "DS9 every connection to MySQL comes in by the one way\n";
// What opens a connection to MySQL: Joomla's factory asked for a driver not of SQLite, a MySQL driver made by its class,
// PHP's own connection, PDO on MySQL. Each must stand in a statement that hands it to DefaultSeal::watched(); PHP's own
// is made by DefaultSeal::mysqli() alone, which no pattern here names.
$opens = '/->getDriver\(\s*(?!\)|[\'"]sqlite[\'"])|\bnew\s+\\\\?(?:[\w\\\\]+\\\\)?(?:MysqliDriver|MysqlDriver|IsolatedMysqli|IsolatedMysql)\s*\(|\bnew\s+\\\\?mysqli\s*\(|\bmysqli_(?:connect|init|real_connect)\s*\(|\bnew\s+\\\\?PDO\s*\(\s*[\'"]mysql/i';
$offenders = [];
$tree = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(\dirname(__DIR__), FilesystemIterator::SKIP_DOTS));

foreach ($tree as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    // The comments out first: a pattern named in one opens nothing.
    $code = '';

    foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
        $code .= \is_array($token) ? (\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? str_repeat("\n", substr_count($token[1], "\n")) : $token[1]) : $token;
    }

    preg_match_all($opens, $code, $found, PREG_OFFSET_CAPTURE);

    foreach ($found[0] as [$text, $at]) {
        // The statement it stands in, from the statement before it.
        $before = substr($code, 0, $at);
        $statement = substr($before, (int) strrpos($before, ';'));

        if (!str_contains($statement, 'DefaultSeal::watched(')) {
            $offenders[] = substr($file->getPathname(), \strlen(\dirname(__DIR__)) + 1) . ':' . (substr_count($before, "\n") + 1);
        }
    }
}

sort($offenders);
$check('[DS9] ★ no file of the harness or of the suites opens a connection to MySQL but by the one way in (DefaultSeal::watched(), DefaultSeal::mysqli())', $offenders, []);

// ── DS10 ────────────────────────────────────────────────────────────────────
echo "DS10 every connection of the process's own to the site's database\n";
$doorSaid = $onSite ? $first(SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1', 'door=1'], cwd: $root, timeout: 300)['output']) : null;

if (!$onSite) {
    $skip++;
    echo "  skip [DS10]: no site's MySQL here (its configuration.php), run the installed copy\n";
} else {
    $check('[DS10] ★ through the one way in: on a second connection and on one of PHP\'s own a write and a locking read of the shop\'s refused, a read runs; a temporary table named as a table of the shop\'s is its connection\'s own, and the shop\'s table on another', \is_array($doorSaid) ? ($doorSaid['door'] ?? null) : $doorSaid, [
        'second write' => 'refused', 'second lock' => 'refused', 'second read' => 'ran', 'temporary' => 'ran', 'its own' => 'ran', 'from another' => 'refused',
        'raw write' => 'refused', 'raw read' => 'ran',
    ]);
}

// ── DS11 ────────────────────────────────────────────────────────────────────
echo "DS11 Joomla's driver connecting under the seal\n";
$connectSaid = $first(SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1', 'connect=1'], cwd: $root, timeout: 120)['output']);
$check('[DS11] ★ watched before it connects: the connection\'s own statement holds nothing, the driver selects its database, the session\'s copy is made at the first statement naming #__session' . ($onSite ? '' : ' (here no connection: the copy cannot be made, is not counted as made, and is tried again)'), $connectSaid, $onSite
    ? ['connected' => [true, 'ran'], 'session' => 'ran', 'held' => true]
    : ['connecting' => 'ran', 'session' => ['session not held', 'session not held'], 'held' => false]);

// ── DS12 ────────────────────────────────────────────────────────────────────
echo "DS12 a consistent read into a table of the process's own\n";
$check('[DS12] ★ at READ COMMITTED for the next statement, an INSERT ... SELECT into a table of its own reads the shop\'s with no lock and runs; at the statement after, or locking, or writing, refused', $first(SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1', 'consistent=1'], cwd: $root, timeout: 120)['output']), [
    'kept' => 'refused',
    'kept at read committed' => ['ran', 'ran'],
    'the next statement alone' => ['ran', 'ran', 'refused'],
    'a locking read at read committed' => ['ran', 'refused'],
    'a write at read committed' => ['ran', 'refused'],
]);

// ── DS5 ─────────────────────────────────────────────────────────────────────
echo "DS5 the runner's lines\n";
$record = $root . '/record.txt';
file_put_contents($record, implode("\n", [
    "write\t#__users\ta-suite.php\tUPDATE `x_users` SET `name` = 'n' WHERE `id` = 7",
    "write\t#__users\tApiCallWorker.php\tUPDATE `x_users` SET `name` = 'n' WHERE `id` = 7",
    "locked read\t#__users\ta-suite.php\tSELECT `id` FROM `x_users` WHERE `id` = 7 FOR UPDATE",
    'a line of no record',
]) . "\n");
$check('[DS5] one line per statement, with how many processes and which scripts; a line of no record is left out', DefaultSeal::lines($record), [
    "write #__users (2 processes: a-suite.php, ApiCallWorker.php): UPDATE `x_users` SET `name` = 'n' WHERE `id` = 7",
    "locked read #__users (1 process: a-suite.php): SELECT `id` FROM `x_users` WHERE `id` = 7 FOR UPDATE",
]);

echo "\ndefault seal: {$pass} passed, {$fail} failed, {$skip} skipped\n";
exit($fail === 0 ? 0 : 1);

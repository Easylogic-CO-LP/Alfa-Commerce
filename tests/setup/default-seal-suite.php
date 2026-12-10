<?php

/**
 * EVERY PROCESS OF A SUITE WRITES DOWN WHAT THE DEFAULT SEAL WOULD REFUSE, AND IS REFUSED NOTHING (RECORD MODE).
 *
 * tests/harness/DefaultSeal.php, attached by SuiteStart where the runner names a record (SuiteRun), watches the site's
 * database driver from when Joomla's container makes it: a statement that writes or locks rows of a table of the
 * site's prefix that the process may not write (not a temporary table of its own, not a table the seam holds or made,
 * not while the seam copies) is written to the suite's record once per process, and runs as it would have. The runner
 * prints each suite's record under its line, not counted.
 *
 *   [DS1] ★ a process SuiteRun starts records what the seal would refuse, each once: Joomla's row of a session in
 *         #__session as a session row, a write as a write, a SELECT that locks rows of a table of the site's and a
 *         write into a table of its own that reads one as locked reads, with
 *         the table and the statement's first 160 characters; a SELECT, a temporary table of its own and a name inside
 *         a string record nothing
 *   [DS2] ★ the record refuses nothing: every statement ran; SuiteStart attaches it at the first class Joomla's own
 *         loaders do not know (the component's first), and the harness's first step on the database (DefaultSeal::begin(),
 *         from ProcessSeam::engage(), IsolatedRun::start(), CliSessionRow::watch()) where none came yet
 *   [DS3] ★ the watch is the runner's doing: the same script with no record named has Joomla's driver unwatched
 *   [DS4] ★ a table the seam holds a copy of, and the seam's own copying of it, record nothing; a table it does not
 *         hold still does (ProcessSeam::lets(), the seal's one rule)
 *   [DS5] the runner's lines: one per statement however many processes ran it, with how many and which scripts
 *   [DS6] Joomla's debug monitor under the watch is the watch's to drop (DebugMonitorOff): the watch stays
 *   [DS7] ★ where the site's driver ran statements before the watch came (Joomla made it before the first class its
 *         own loaders do not know), the record says so first: how many, and the first statement it saw
 *
 * The statements change no row: each names a row no table holds, or WHERE 1 = 0; the temporary table is the process's
 * own. The seam's copies (DS4) are made and dropped in the process, its folders removed at its end. Writes only in a
 * folder of its own in the system's temporary folder, removed at the end.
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

    // [DS7] a statement before the record's watch came: no class Joomla's own loaders do not know was asked yet.
    if ($site && $db->getServerType() === 'mysql') {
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

    $said = ['before' => $unwatched, 'watched' => $db->getMonitor() instanceof DefaultSealWatch, 'type' => $db->getServerType(), 'site' => $site, 'ran' => []];

    // The statements, on the site's MySQL alone.
    if ($site && $db->getServerType() === 'mysql') {
        $run = bin2hex(random_bytes(4));
        $statements = [
            'select' => 'SELECT 1',
            'session' => 'DELETE FROM `#__session` WHERE `session_id` = ' . $db->quote('alfa-default-seal-' . $run),
            'write' => "UPDATE `#__users` SET `name` = `name` WHERE `name` = '#__session' AND 1 = 0",
            'lock' => 'SELECT `id` FROM `#__users` WHERE 1 = 0 FOR UPDATE',
            'temporary' => 'CREATE TEMPORARY TABLE `#__zdefaultseal_' . $run . '` (`id` INT NOT NULL)',
            'own' => 'INSERT INTO `#__zdefaultseal_' . $run . '` (`id`) VALUES (1)',
        'read' => 'INSERT INTO `#__zdefaultseal_' . $run . '` (`id`) SELECT `id` FROM `#__users` WHERE 1 = 0',
            'dropped' => 'DROP TEMPORARY TABLE `#__zdefaultseal_' . $run . '`',
            'again' => "UPDATE `#__users` SET `name` = `name` WHERE `name` = '#__session' AND 1 = 0",
        ];

        foreach ($statements as $what => $sql) {
            $db->setQuery($sql)->execute();
            $said['ran'][] = $what;
        }

        if (isset($options['seam'])) {
            require_once \dirname(__DIR__) . '/harness/ProcessSeam.php';

            try {
                ProcessSeam::engage($db, 'languages');
                $db->setQuery('UPDATE `#__languages` SET `title` = `title` WHERE 1 = 0')->execute();
                $db->setQuery('UPDATE `#__viewlevels` SET `title` = `title` WHERE 1 = 0')->execute();
                $said['seam'] = ProcessSeam::holds('languages');
            } catch (\Throwable $e) {
                $said['seam'] = 'the seam could not be engaged here: ' . $e->getMessage();
            }
        }
    }

    // [DS6] a driver of the site's kind with Joomla's debug monitor, never connected; where the watch is SuiteRun's.
    if (!class_exists('DefaultSeal', false)) {
        echo json_encode($said) . "\n";
        exit(0);
    }

    // The site's prefix, as the watch takes a driver of the site's alone (build 88: a prefix of its own, not watched).
    $debugged = new \Joomla\Database\Mysqli\MysqliDriver(['host' => '127.0.0.1', 'user' => 'none', 'password' => '', 'database' => 'none', 'prefix' => $db->getPrefix(), 'monitor' => new \Joomla\Database\Monitor\DebugMonitor()]);
    DefaultSeal::watch($debugged);
    $before = $debugged->getMonitor();
    $said['debug'] = [
        $before instanceof DefaultSealWatch && $before->inner instanceof \Joomla\Database\Monitor\DebugMonitor,
        DefaultSeal::dropDebug($debugged),
        $debugged->getMonitor() === $before && $before instanceof DefaultSealWatch && $before->inner === null,
    ];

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

echo "Every process of a suite writes down what the default seal would refuse, and is refused nothing\n" . str_repeat('=', 70) . "\n";

$root = sys_get_temp_dir() . '/alfa-default-seal-suite-' . bin2hex(random_bytes(3));
mkdir($root, 0700);
ProcessEnd::folder($root);
$script = basename(__FILE__);

// ── DS1, DS2 ────────────────────────────────────────────────────────────────
echo "DS1 and DS2 the record of a process the runner starts\n";
$run = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1'], cwd: $root, timeout: 120);
$said = $first($run['output']);

if (!\is_array($said) || !isset($said['watched'])) {
    $fail++;
    echo '  FAIL the process did not answer: ' . json_encode($said, JSON_UNESCAPED_SLASHES) . "\n";
    echo "\ndefault seal: {$pass} passed, {$fail} failed, {$skip} skipped\n";
    exit(1);
}

$onSite = ($said['site'] ?? false) === true && ($said['type'] ?? '') === 'mysql';
$check('[DS2] ★ SuiteStart attaches the record at the first class Joomla\'s own loaders do not know: Joomla\'s driver of the site watched from then', [$said['before'] ?? null, $said['watched']], [false, true]);
$begun = SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1', 'begin=1'], cwd: $root, timeout: 120);
$check('[DS2] ★ where none came yet, the harness\'s first step on the database begins it (DefaultSeal::begin())', $first($begun['output'])['watched'] ?? null, true);
$check('[DS6] Joomla\'s debug monitor under the watch is the watch\'s to drop: the watch stays', $said['debug'] ?? null, [true, true, true]);

if (!$onSite) {
    $skip += 2;
    echo "  skip [DS1], [DS2] the statements: no site's MySQL here (its configuration.php), run the installed copy\n";
} else {
    // How many statements came before the watch is the site's (Joomla's own on connecting, then the arm's one): said, not
    // counted here (build 88: 2 on the demo).
    $kinds = array_map(static fn (string $line): string => (string) preg_replace('/^record began late after \d+ statements?/', 'record began late after N statements', strstr($line, '): ', true) . ')'), $run['sealed']);
    $check('[DS1] ★ the session row, the write and the lock, each once, by kind, table and process; nothing else; [DS7] first, where the watch came late, how many statements it could not see', $kinds, [
        'record began late after N statements (1 process: ' . $script . ')',
        'session row #__session (1 process: ' . $script . ')',
        'write #__users (1 process: ' . $script . ')',
        'locked read #__users (1 process: ' . $script . ')',
        'locked read #__users (1 process: ' . $script . ')',
    ]);
    $check('[DS1] ★ each with the statement\'s first 160 characters, the site\'s prefix in it; [DS7] the first statement the watch saw', array_map(
        static fn (string $line): bool => preg_match('/\): (SELECT 1$|DELETE FROM `\w+session`|UPDATE `\w+users` SET|SELECT `id` FROM `\w+users` WHERE 1 = 0 FOR UPDATE|INSERT INTO `\w+zdefaultseal_\w+` \(`id`\) SELECT)/', $line) === 1,
        $run['sealed'],
    ), [true, true, true, true, true]);
    $check('[DS2] ★ the record refused nothing: every statement ran', $said['ran'] ?? null, ['select', 'session', 'write', 'lock', 'temporary', 'own', 'read', 'dropped', 'again']);
}

// ── DS3 ─────────────────────────────────────────────────────────────────────
echo "DS3 the same script with no record named\n";
// This process's environment but the record: a suite run by hand names none, and neither does a process SuiteRun did not start.
$environment = getenv();
unset($environment[DefaultSeal::RECORD]);
$process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $environment);
$plain = \is_resource($process) ? (string) stream_get_contents($pipes[1]) : '';

if (\is_resource($process)) {
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
}

$check('[DS3] ★ with no record named, no watch: the record is the runner\'s doing', ($first($plain)['watched'] ?? null), false);

// ── DS4 ─────────────────────────────────────────────────────────────────────
echo "DS4 the seam's copies\n";
$seamRun = $onSite ? SuiteRun::run(command: [PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'child=1', 'seam=1'], cwd: $root, timeout: 300) : ['output' => '', 'sealed' => []];
$seamSaid = $onSite ? $first($seamRun['output']) : ['seam' => 'no site\'s MySQL here (its configuration.php), run the installed copy'];

if (!\is_array($seamSaid) || ($seamSaid['seam'] ?? null) !== true) {
    $skip++;
    echo '  skip [DS4]: ' . (\is_array($seamSaid) ? (string) ($seamSaid['seam'] ?? 'no answer') : (string) $seamSaid) . "\n";
} else {
    $tables = array_map(static fn (string $line): string => preg_replace('/^(?:session row|write) (\S+) .*$/', '$1', $line) ?? '', $seamRun['sealed']);
    $check('[DS4] ★ the copy held and the seam\'s copying record nothing; a table not held still does', [
        \in_array('#__languages', $tables, true), \in_array('#__viewlevels', $tables, true),
    ], [false, true]);
}

// ── DS5 ─────────────────────────────────────────────────────────────────────
echo "DS5 the runner's lines\n";
$record = $root . '/record.txt';
file_put_contents($record, implode("\n", [
    "write\t#__users\ta-suite.php\tUPDATE `x_users` SET `name` = 'n' WHERE `id` = 7",
    "write\t#__users\tApiCallWorker.php\tUPDATE `x_users` SET `name` = 'n' WHERE `id` = 7",
    "session row\t#__session\ta-suite.php\tINSERT INTO `x_session` (`session_id`) VALUES ('s')",
    'a line of no record',
]) . "\n");
$check('[DS5] one line per statement, with how many processes and which scripts; a line of no record is left out', DefaultSeal::lines($record), [
    "write #__users (2 processes: a-suite.php, ApiCallWorker.php): UPDATE `x_users` SET `name` = 'n' WHERE `id` = 7",
    "session row #__session (1 process: a-suite.php): INSERT INTO `x_session` (`session_id`) VALUES ('s')",
]);

echo "\ndefault seal: {$pass} passed, {$fail} failed, {$skip} skipped\n";
exit($fail === 0 ? 0 : 1);

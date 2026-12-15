<?php

/**
 * THE ISOLATED RUN'S TABLES STAND BESIDE THE SHOP'S OWN ON ITS DATABASE.
 *
 * On a site, tests/harness/IsolatedRun.php makes the component's tables from its install SQL under a prefix of the
 * run's own. InnoDB keeps a constraint's name once per database, so a copy of a table keeping the name of the shop's
 * own foreign key was refused (build 72: errno 121 on the copy of the cart's coupons, fk_cart_coupons_cart), and the two
 * suites that make every table stopped before their first arm. The run names each constraint with its prefix.
 *
 *   [IR1] ★ every CREATE TABLE of the install SQL, as the run sends it to MySQL: each named constraint carries the
 *         run's prefix, no name is one of the shop's, each is one of its own, within MySQL's 64 characters under the
 *         longest prefix a run makes; every foreign key is kept, referencing the run's own tables
 *   [IR2] nothing else of a statement changes: without the prefix it is the install SQL's own
 *
 * The server refuses to drop a table another references (build 73: field-values-subform and field-values-save-reach
 * ended on errno 1451 when the run dropped its tables, the cart before its coupons), and a request of Joomla's own reads
 * tables the run did not make (build 73: field-new-value, #__template_styles under the run's prefix).
 *
 *   [IR3] ★ the drop order: every table of the install SQL before each table it references, a made chain child first,
 *         a table that references itself no reason to wait, a ring last
 *   [IR4] ★ on a site's MySQL (the installed copy): a run of the cart and its coupons, a row in each, ended and one
 *         stopped by an error, leaves no table and no folder of its own; the run holds Joomla's tables, empty but the
 *         component's own row, whose settings name the run's upload folder and download store alone (the media code and
 *         the store take them, the store's guard files land there, and no file there is one no row names, never the
 *         shop's folders), and none of the component's tables it did not make
 *
 * A run whose processes work together holds the shop's tables it needs under its prefix, as the shop has them, and its
 * workers boot on that prefix; in each of its processes a statement naming a table outside the prefix is refused.
 *
 *   [IR5] ★ on a site's MySQL: no table of the run that holds people's or orders' data holds a row the run did not
 *         make, no row of its payment and shipping methods and no setting of a payment or shipping plugin comes from
 *         the shop, the rest of its configuration comes with the shop's rows, the template styles among them (a run
 *         renders with the site's default template), the shop's own as they were, the runner's slots with the
 *         gates shut, the shop's open, and an upload folder and a download store of the run's own (under the site's tmp),
 *         where no file of the shop's is taken for one no row names and the store's guard files land, gone with the run; a worker of the run holds a lock on the run's own order
 *         while a second one queues behind it until the first commits; a statement naming the shop's orders, in the
 *         run's process and in a worker, is refused and counted for the run; a worker booted on the shop's tables (the
 *         run's entry taken from its environment) is refused before it runs anything; no table of the run is left
 *   [IR6] a shop table as SHOW CREATE TABLE gives it, laid in the run: its name, the table its key references and the
 *         key's name under the run's prefix, nothing else changed
 *   [IR7] the guard's reading of a statement: a table named as written, in backquotes, in any case, or as a whole
 *         string, and no other word or part of a string
 *   [IR8] ★ on a site's MySQL: the tables a killed run left are dropped by the next run of its word, which names
 *         them, and no table of the shop's is
 *   [IR9] ★ every table that holds people's or orders' data is laid empty, and so are the shop's methods with their
 *         scopes; the configuration the product reads comes with the shop's rows, the payment and shipping plugins'
 *         settings blank
 *   [IR10] ★ no process of a run reaches the mailer: a message the run's process sends through the container's mailer
 *         (in a run in memory, and on a site) and one a worker of the run sends (on a site, in [IR5]'s run) are each
 *         refused as Joomla refuses with mail off, and MailOff names both, from the run's log folder
 *   [IR11] ★ the run's end comes last, and in the process that started the run alone: a helper's own end, queued one
 *         level deep as the harness's helpers queue theirs, still finds the run's log folder; a process forked from
 *         the run's that ends with its shutdown functions leaves it; when the run's process ends it is gone (on a site
 *         the run's tables go by the same end)
 *   [IR14] ★ the run's files: a run in memory (as on a site, ITS FILES) has its own upload folder and download store
 *         under the root it runs from, which the media code and the download store take (the store's guard files
 *         there), before and after the suite sets Joomla's components (IsolatedRun::components()); components set
 *         past it fall back to the root's images/commerce (why the rule is one place); the folders are gone once the run
 *         ended; and no suite that starts a run sets Joomla's components but through IsolatedRun::components()
 *   [IR16] ★ a run in memory leaves no folder of its own however its process ends but by SIGKILL (harness
 *         ProcessEnd): its end, an exit with a failure, an uncaught exception, a shutdown function of the suite's that
 *         exits first, SIGTERM (the tables of a run on a site go the same way: [IR4] and process-end [PE1])
 *   [IR15] ★ what a run in memory lacks of an SQLite is read by its version alone, each feature by the version that
 *         brought it: below 3.24.0 UPSERT, below 3.16.0 pragma_table_info() too, nothing from 3.24.0 on; an arm in
 *         memory is skipped only then, naming the version found and what it lacks
 *   [IR13] ★ a process of a run keeps its cache as the seam keeps a process's (ProcessSeam::ownCache()): caching off,
 *         the cache in a folder of its own in the system's temporary folder, gone when the process ends; its log lines
 *         go to the run's log folder, never the site's
 *   [IR12] ★ on a site's MySQL, in [IR5]'s run: a REST request of the run (ApiCall, whose worker adopts the run) makes
 *         a currency, and the next request reads it; each answer states the run's prefix; the currency is in the run's
 *         table and not in the shop's, and the requests named no table outside the run
 *   [IR17] ★ on a site's MySQL: a run started by a suite's first lines, its site's framework booted and nothing of the
 *         component's reachable yet, no application, lays the shop's orders and shuts the runner's gates in its slots
 *         (ProcessSeam::extensionClasses(): build 87 stopped 46 suites there, the runner's class not found)
 *   [IR20] ★ a run asked with a word of the wrong form fails the suite (exit 1) with a FAIL line naming the word, never
 *         an environment skip (build 92: four suites with such a word were skipped, exit 2, in every build since 88)
 *   [IR19] ★ on a site's MySQL: a run whose process holds the seam's copies of its own tables (a kit engaged on the
 *         run's driver) leaves none of its tables at its end (build 88: every run left the tables the seam held, a DROP
 *         TABLE reaching the copy of the same name)
 *   [IR18] ★ on a site's MySQL: a run whose extensions table is a suite's own, narrower than the shop's, holds the
 *         component's row with the columns both have, its settings naming the run's folders (build 87: translation-reads
 *         stopped there, a column the suite's table lacks)
 *   [IR21] ★ no number a run gives is one the shop gives (IsolatedRun, ITS NUMBERS): every table of a run that numbers
 *         its own rows starts at the run's range, in memory and on a site's MySQL, whichever way it was laid; the first
 *         user, order and product of a run are numbered from it, a row with a number of its own keeps it, and a number
 *         column too small for the range is left as it is. ★ A row of the shop's that names the number its next user,
 *         order or product will have is not told as the run's (ProcessSeam::attribution()), and one that names the
 *         run's is. A process of the run reads the same range; the seam's copies of the run's tables number from a
 *         range above it
 *
 * IR1 to IR3, IR6, IR7 and IR9 read the package's install SQL and the harness, no database is reached; IR10 runs a run in
 * memory, and its worker on a site; IR11, IR13, IR14 and IR16 run a run in memory; IR21 runs one in memory and one on a
 * site; IR4, IR5, IR8, IR12, IR17, IR18 and IR19 run only on a site (SKIP elsewhere).
 *
 *   php tests/setup/isolated-run-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/isolated-run-suite.php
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
$repository = \dirname(__DIR__, 2);
$installSql = is_file($repository . '/administrator/sql/install.mysql.utf8.sql')
    ? $repository . '/administrator/sql/install.mysql.utf8.sql'
    : $repository . '/sql/install.mysql.utf8.sql';

if (!is_file($docroot . '/administrator/includes/defines.php') || !is_file($installSql)) {
    fwrite(STDERR, "Run with joomla=<docroot>: Joomla's database classes and the component's install SQL are read.\n");
    exit(2);
}

// [IR17]'s run, in a process of its own booted as a suite's first lines are: the site's framework, nothing of the
// component's reachable (no namespace of the repository's, no application), then the run on the shop's orders. What
// its slots hold of the runner's gates is printed for the suite.
if (isset($options['early'])) {
    \define('_JEXEC', 1);
    \define('JPATH_BASE', $docroot);
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    require $docroot . '/includes/defines.php';
    require $docroot . '/includes/framework.php';
    require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
    $runner = 'Alfa\\Component\\Alfa\\Administrator\\Service\\Task\\Runner';
    // Whether the component's namespace is known yet, asked of the class loader's list: asking for the class itself
    // would make Composer's loader remember it as missing, and never look for it again (build 88, IR17).
    $composer = include JPATH_LIBRARIES . '/vendor/autoload.php';
    $before = isset($composer->getPrefixesPsr4()['Alfa\\Component\\Alfa\\Administrator\\']);
    $early = IsolatedRun::start(docroot: $docroot, installed: true, word: 'zirearly', settings: []);
    $early->heldOrders();
    $edb = $early->db;
    $gates = 'name IN (' . implode(', ', array_map([$edb, 'quote'], [$runner::GATE_PAGE, $runner::GATE_ENDPOINT, $runner::GATE_API])) . ')';
    echo json_encode([
        'reachable before' => $before,
        'gates' => (int) $edb->setQuery("SELECT COUNT(*) FROM `#__alfa_task_slots` WHERE {$gates}")->loadResult(),
        'shut' => (int) $edb->setQuery("SELECT COUNT(*) FROM `#__alfa_task_slots` WHERE {$gates} AND lease_until = '9999-12-31 23:59:59.999'")->loadResult(),
    ]) . "\n";
    exit(0);
}

// [IR5]'s run boots the site as a suite does, for the workers it starts; every other part reaches Joomla through
// bootstrap.php alone.
$lock = isset($options['lock']);
$numbers = (string) ($options['numbers'] ?? '');
$framework = $lock || \in_array($numbers, ['site', 'process'], true);
\define('_JEXEC', 1);
\define('JPATH_BASE', $framework ? $docroot : $docroot . '/administrator');

if ($framework) {
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/';
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    require $docroot . '/includes/defines.php';
    require $docroot . '/includes/framework.php';
} else {
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
}

\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', is_dir($repository . '/administrator/src') ? $repository . '/administrator/src' : $repository . '/src');
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Mysqli\MysqliDriver;

$installed = !is_dir($repository . '/administrator/src');

/**
 * Joomla's application of a process of the run, as a suite makes its own before the product reads its settings: Joomla
 * reads a component's settings through its cache, which asks for the application (build 87: [IR4]'s and [IR5]'s runs
 * stopped at the first setting the media code read, "Failed to start application").
 *
 * @param class-string<\Joomla\CMS\Application\CMSApplication> $class The application, the administrator's or the site's.
 */
function ir_application(string $class): void
{
    // The request a web server would hand PHP, as every suite that makes an application sets it: with none, Joomla
    // reads the script's own path as the address and cannot parse it (build 90, IR4, IR5, IR10 and IR12: "Could not
    // parse the requested URI http:///<the site's root>/administrator/...").
    $administrator = is_a($class, \Joomla\CMS\Application\AdministratorApplication::class, true);
    $_SERVER['HTTP_HOST'] ??= 'localhost';
    $_SERVER['REQUEST_URI'] = $administrator ? '/administrator/index.php' : '/index.php';
    $_SERVER['SCRIPT_NAME'] = $_SERVER['REQUEST_URI'];
    $_SERVER['REQUEST_METHOD'] ??= 'GET';
    $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
    $container = Factory::getContainer();
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
        ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
    Factory::$application = $container->get($class);
}

/**
 * A process's answer: its line of JSON, whatever the harness printed before it (build 90: OwnShop's "fixture ids:" line
 * came first, and the answer read was that line, in IR5, IR10 and IR12).
 *
 * @param string $said What the process printed.
 */
function ir_answer(string $said): mixed
{
    foreach (preg_split('~\r\n|\r|\n~', $said) ?: [] as $line) {
        if (str_starts_with(trim($line), '{')) {
            return json_decode(trim($line), true);
        }
    }

    return null;
}

// [IR4]'s run, in a process of its own: the cart and its coupons, a row in each, the media's records the media code
// reads (build 92: the run lacked them, "Table ..._alfa_media doesn't exist"), every other table of Joomla's, then its
// end, as asked. What it holds is printed for the suite, which judges it.
if (isset($options['child'])) {
    $child = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zir' . $options['child'], settings: []);
    $child->componentTables(installSql: $installSql, tables: ['alfa_cart', 'alfa_cart_coupons', 'alfa_meta', 'alfa_media']);
    $child->siteTables();
    $cdb = $child->db;
    $cdb->setQuery("INSERT INTO `#__alfa_cart` (`id`, `id_user_info_delivery`, `id_user_info_invoice`, `id_currency`, `id_customer`, `added`, `updated`, `recognize_key`) VALUES (1, 0, 0, 0, 0, '2026-01-01 00:00:00', '2026-01-01 00:00:00', '" . str_repeat('a', 64) . "')")->execute();
    $cdb->setQuery("INSERT INTO `#__alfa_cart_coupons` (`id_cart`, `code`) VALUES (1, 'RUN')")->execute();
    $prefix = $cdb->getPrefix();
    $tables = $cdb->getTableList();
    $component = "type = 'component' AND element = 'com_alfa'";

    if ($installed) {
        ir_application(\Joomla\CMS\Application\AdministratorApplication::class);
    }

    $uploadRoot = $installed ? \Alfa\Component\Alfa\Administrator\Helper\MediaHelper::getUploadRoot() : '';
    echo json_encode([
        'prefix' => $prefix,
        'extensions' => \in_array($prefix . 'extensions', $tables, true) ? (int) $cdb->setQuery("SELECT COUNT(*) FROM `#__extensions` WHERE NOT ({$component})")->loadResult() : null,
        'component' => \in_array($prefix . 'extensions', $tables, true)
            ? json_decode((string) $cdb->setQuery("SELECT params FROM `#__extensions` WHERE {$component}")->loadResult(), true) : null,
        'upload' => [$uploadRoot === rtrim(JPATH_ROOT, '/') . '/' . IsolatedRun::folderOf($prefix), $uploadRoot !== '' && is_dir($uploadRoot),
            $installed ? \Alfa\Component\Alfa\Administrator\Helper\MediaHelper::findUntrackedFiles() : null],
        'store' => (string) IsolatedRun::downloadStore(),
        'stored' => $installed ? [\Alfa\Component\Alfa\Administrator\Service\Download\Storage::root() === IsolatedRun::downloadStore(),
            is_file(IsolatedRun::downloadStore() . '/.htaccess')] : null,
        'items' => \in_array($prefix . 'alfa_items', $tables, true),
        'coupons' => (int) $cdb->setQuery('SELECT COUNT(*) FROM `#__alfa_cart_coupons`')->loadResult(),
    ]) . "\n";

    if ($options['child'] === 'dies') {
        throw new RuntimeException('the run stops here, as [IR4] asks');
    }

    exit(0);
}

// [IR20]'s run, in a process of its own: a word of the wrong form.
if (isset($options['badword'])) {
    IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zBad-Word', settings: []);
    echo "started\n";
    exit(0);
}

// [IR19]'s run, in a process of its own: the seam engaged on the run's driver, as a kit does on a run (its copies are
// temporary tables with the run's own names); the run's prefix is printed, and the process ends.
if (isset($options['copied'])) {
    $copied = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zircopied', settings: []);
    // Every table of the component and of the site, as the seam's copies take the runner's and the methods' ones.
    $copied->componentTables(installSql: $installSql);
    $copied->siteTables();
    ProcessSeam::engage($copied->db, 'languages');
    echo json_encode(['prefix' => $copied->db->getPrefix(), 'holds' => ProcessSeam::holds('languages')]) . "\n";
    exit(0);
}

// [IR21]: a process a run started, which adopts the run before it reads the database, says the range it is on.
if ($numbers === 'process') {
    IsolatedRun::adopt();
    echo json_encode(['base' => IsolatedRun::base()]) . "\n";
    exit(0);
}

// [IR21]'s runs, each in a process of its own, one on a site and one in memory: the component's tables of a site as the
// shop has them, and one of an install SQL of the suite's own whose number column is too small for the range; in memory
// the component's tables from its install SQL. What its tables number is printed for the suite.
if ($numbers !== '') {
    $onSite = $numbers === 'site';
    $numbered = IsolatedRun::start(docroot: $docroot, installed: $onSite, word: 'zirnumber', settings: []);
    $ndb = $numbered->db;
    $small = tempnam(sys_get_temp_dir(), 'zir');
    file_put_contents($small, "CREATE TABLE IF NOT EXISTS `#__alfa_zir_small` (\n  `id` smallint NOT NULL AUTO_INCREMENT,\n  `n` int(11) NOT NULL,\n  PRIMARY KEY (`id`)\n);\n");

    if ($onSite) {
        $numbered->heldOrders();
        $numbered->siteTables();
        $numbered->componentTables(installSql: $small);
    } else {
        $numbered->componentTables(installSql: $installSql);
    }

    unlink($small);
    $said = ['starts' => [], 'others' => [], 'made' => []];
    // Where each table that numbers its own rows starts, before the run makes one: from the run's range, or not.
    foreach ($ndb->getTableList() as $table) {
        if ($onSite && !str_starts_with($table, $ndb->getPrefix())) {
            continue;
        }

        $definition = (string) ($onSite ? $ndb->setQuery('SHOW CREATE TABLE ' . $ndb->quoteName($table))->loadRow()[1]
            : $ndb->setQuery('SELECT sql FROM sqlite_master WHERE name = ' . $ndb->quote($table))->loadResult());

        if (!str_contains($definition, $onSite ? ' AUTO_INCREMENT,' : ' AUTOINCREMENT')) {
            continue;
        }

        $next = $onSite ? (preg_match('/\bAUTO_INCREMENT=(\d+)/', $definition, $number) === 1 ? (int) $number[1] : 1)
            : 1 + (int) $ndb->setQuery('SELECT seq FROM sqlite_sequence WHERE name = ' . $ndb->quote($table))->loadResult();
        $said[$next === IsolatedRun::base() + 1 ? 'starts' : 'others'][] = substr($table, \strlen($ndb->getPrefix()));
    }

    $moment = gmdate('Y-m-d H:i:s');
    $rows = [
        'alfa_orders' => ['id_currency' => 0, 'modified' => $moment, 'created' => $moment],
        'alfa_items' => ['id_category_default' => 0, 'modified' => $moment],
    ] + ($onSite ? ['users' => ['name' => 'Alfa test run numbers', 'username' => 'alfa-run-numbers', 'email' => 'alfa-run-numbers@example.invalid', 'registerDate' => $moment, 'params' => '{}']] : []);
    $insert = static function (string $table, array $row) use ($ndb): int {
        $object = (object) $row;
        $ndb->insertObject('#__' . $table, $object);

        return (int) $ndb->insertid();
    };

    foreach ($rows as $table => $row) {
        $first = $insert($table, $row);
        // A row with a number of its own, which none of the shop's has, keeps it, and the next one goes on from the range.
        $stated = IsolatedRun::base() - 1;
        $insert($table, ['id' => $stated] + array_merge($row, $table === 'users' ? ['username' => 'alfa-run-stated', 'email' => 'alfa-run-stated@example.invalid'] : []));
        $second = $insert($table, array_merge($row, $table === 'users' ? ['username' => 'alfa-run-second', 'email' => 'alfa-run-second@example.invalid'] : []));
        $said['made'][$table] = [$first, $second, (int) $ndb->setQuery('SELECT COUNT(*) FROM ' . $ndb->quoteName('#__' . $table) . ' WHERE id = ' . $stated)->loadResult()];
        FixtureIds::id($table, $first);
    }

    if ($onSite) {
        $said['small'] = [$insert('alfa_zir_small', ['n' => 1]), $ndb->setQuery("SHOW COLUMNS FROM `#__alfa_zir_small` WHERE Field = 'id'")->loadAssoc()['Type']];
        // The shop's next numbers, read on the census's connection, and what a row of the shop's that names them is.
        $census = BackgroundTables::second();
        $site = (string) IsolatedRun::site();
        $names = ['users' => 'user_id', 'alfa_orders' => 'id_order', 'alfa_items' => 'item_id'];
        $next = static fn (string $table): int => preg_match('/\bAUTO_INCREMENT=(\d+)/', (string) $census->setQuery('SHOW CREATE TABLE ' . $census->quoteName($site . $table))->loadRow()[1], $number) === 1 ? (int) $number[1] : 1;
        $said['shop names'] = array_map(static fn (string $table, string $column): ?string => ProcessSeam::attribution([$column => $next($table)]), array_keys($names), $names);
        $said['run names'] = array_map(static fn (string $table): bool => ProcessSeam::attribution(['payload' => '{"about":' . $said['made'][$table][1] . '}']) !== null, array_keys($names));
        $said['shop small'] = array_map(static fn (array $row): string => $row[0] . '.' . $row[1] . ' ' . $row[2], $census->setQuery(
            'SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ' . $census->quote(str_replace('_', '\\_', $site) . '%')
            . " AND EXTRA LIKE '%auto_increment%' AND DATA_TYPE IN ('tinyint', 'smallint', 'mediumint') ORDER BY TABLE_NAME",
        )->loadRowList() ?: []);
        $process = ir_answer((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg('joomla=' . $docroot) . ' numbers=process 2>/dev/null'));
        $said['process'] = ($process['base'] ?? null) === IsolatedRun::base();
        // The seam's copies of the run's tables, made by this process on the run's driver.
        ProcessSeam::engage($ndb, 'alfa_items');
        $said['copy'] = [ProcessSeam::base() - IsolatedRun::base() >= 10_000, ProcessSeam::insert('alfa_items', $rows['alfa_items']) > ProcessSeam::base()];
    }

    echo json_encode(['base' => IsolatedRun::base()] + $said) . "\n";
    exit(0);
}

// [IR18]'s run, in a process of its own: an extensions table of its own, narrower than the shop's (as a suite lays one
// before siteTables()), then the site's other tables; the component's row it holds is printed for the suite.
if (isset($options['narrow'])) {
    $narrow = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zirnarrow', settings: []);
    $narrow->db->setQuery('CREATE TABLE `#__extensions` (`extension_id` INTEGER PRIMARY KEY, `type` VARCHAR(20), `element` VARCHAR(100), `params` TEXT)' . $narrow->options)->execute();
    $narrow->siteTables();
    $settings = json_decode((string) $narrow->db->setQuery("SELECT `params` FROM `#__extensions` WHERE `type` = 'component' AND `element` = 'com_alfa'")->loadResult(), true);
    echo json_encode([
        'upload' => ($settings['media_save_location'] ?? null) === IsolatedRun::uploadFolder(),
        'store' => ($settings['downloads_storage_path'] ?? null) === IsolatedRun::downloadStore(),
    ]) . "\n";
    exit(0);
}

// [IR10]'s run in memory, in a process of its own: a message sent through the container's mailer, as the product sends
// one, and what MailOff kept of it.
if (isset($options['mail'])) {
    IsolatedRun::start(docroot: $docroot, installed: false, word: 'zirmail', settings: []);
    $mailer = Factory::getContainer()->get(\Joomla\CMS\Mail\MailerFactoryInterface::class)->createMailer();

    try {
        $mailer->addRecipient('test@easylogic.gr');
        $mailer->setSubject('IR10 the run\'s process');
        $mailer->setBody('isolated run');
        $outcome = $mailer->Send() === false ? 'not sent' : 'sent';
    } catch (\Joomla\CMS\Mail\Exception\MailDisabledException) {
        $outcome = 'refused';
    }

    echo json_encode(['mailer' => $mailer::class, 'outcome' => $outcome, 'kept' => MailOff::refused()], JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

// [IR11]'s run in memory, in a process of its own: a helper's own end queued one level deep, and a process forked from
// the run's that ends with its shutdown functions. The helper's end writes what it found to the file the suite names.
if (isset($options['end'])) {
    IsolatedRun::start(docroot: $docroot, installed: false, word: 'zirend', settings: []);
    $log = (string) Factory::getContainer()->get('config')->get('log_path');
    $probe = (string) $options['end'];
    register_shutdown_function(static function () use ($log, $probe): void {
        register_shutdown_function(static function () use ($log, $probe): void {
            file_put_contents($probe, json_encode(['helper' => is_dir($log)]));
        });
    });
    $forked = pcntl_fork();

    if ($forked === 0) {
        exit(0);
    }

    pcntl_waitpid($forked, $status);
    echo json_encode(['log' => $log, 'forked' => $forked > 0 && pcntl_wifexited($status), 'after fork' => is_dir($log)]) . "\n";
    exit(0);
}

// [IR14]'s run in memory, in a process of its own: where its media code and its download store work, before and after
// the suite sets Joomla's components through the run, and once they are set past it.
// [IR16]'s runs in memory, each in a process of its own, ended the way asked: it says its folders, then ends.
if (isset($options['ends'])) {
    IsolatedRun::start(docroot: $docroot, installed: false, word: 'zirends', settings: []);
    echo json_encode([rtrim(JPATH_ROOT, '/') . '/' . IsolatedRun::uploadFolder(), (string) IsolatedRun::downloadStore()], JSON_UNESCAPED_SLASHES), "\n";
    fflush(STDOUT);

    match ($options['ends']) {
        'exit' => exit(1),
        'throw' => throw new RuntimeException('the run stops here, as [IR16] asks'),
        'shutdown-exit' => register_shutdown_function(static function (): void {
            exit(1);
        }),
        'wait' => (static function (): void {
            for ($second = 0; $second < 30; $second++) {
                sleep(1);
            }
        })(),
        default => null,
    };

    exit(0);
}

if (isset($options['files'])) {
    $files = IsolatedRun::start(docroot: $docroot, installed: false, word: 'zirfiles', settings: []);
    $files->componentTables(installSql: $installSql, tables: ['alfa_meta']);
    $root = rtrim(JPATH_ROOT, '/') . '/';
    $read = static fn (): array => [
        \Alfa\Component\Alfa\Administrator\Helper\MediaHelper::getUploadRoot() === $root . IsolatedRun::uploadFolder(),
        \Alfa\Component\Alfa\Administrator\Service\Download\Storage::root() === IsolatedRun::downloadStore(),
    ];
    $said = ['at start' => $read()];
    IsolatedRun::components(['com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{"new_days":30}'])]);
    $said['set'] = [...$read(), \Joomla\CMS\Component\ComponentHelper::getParams('com_alfa')->get('new_days')];
    $said['guarded'] = array_map(static fn (string $guard): bool => is_file(IsolatedRun::downloadStore() . '/' . $guard), \Alfa\Component\Alfa\Administrator\Service\Download\Storage::GUARD_FILES);
    $said['folders'] = [$root . IsolatedRun::uploadFolder(), (string) IsolatedRun::downloadStore()];
    // Set past it, as a suite without the rule would: the component's settings name no folder of the run's.
    Components::set([
        'com_alfa' => new \Joomla\CMS\Component\ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1, 'params' => '{}']),
    ]);
    $said['past it'] = \Alfa\Component\Alfa\Administrator\Helper\MediaHelper::getUploadRoot() === $root . 'images/commerce';
    echo json_encode($said, JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

// [IR13]'s run in memory, in a process of its own: where its cache and its log lines are kept.
if (isset($options['own'])) {
    IsolatedRun::start(docroot: $docroot, installed: false, word: 'zirown', settings: []);
    $config = Factory::getContainer()->get('config');
    echo json_encode([
        'caching' => (int) $config->get('caching'), 'handler' => (string) $config->get('cache_handler'), 'cache' => (string) $config->get('cache_path'),
        'folder' => ProcessSeam::cacheFolder(), 'log' => (string) $config->get('log_path'),
    ], JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

// [IR8]'s runs, in processes of their own: one that is killed while its tables stand, and the next run of its word.
if (isset($options['plant'])) {
    $planted = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zirsweep', settings: []);
    $planted->componentTables(installSql: $installSql, tables: ['alfa_cart', 'alfa_cart_coupons']);
    $own = $planted->db->getPrefix();
    echo json_encode(['tables' => array_values(array_filter($planted->db->getTableList(), static fn (string $table): bool => str_starts_with($table, $own)))]) . "\n";
    fflush(STDOUT);
    // Ended by the suite with SIGKILL, so its tables stand as a killed run's do.
    sleep(60);
    exit(0);
}

if (isset($options['sweep'])) {
    $sweeping = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zirsweep', settings: []);
    echo json_encode(['swept' => $sweeping->swept]) . "\n";
    exit(0);
}

// [IR5]'s run, in a process of its own booted as a suite is: the orders as the shop has them, an order of the run's own,
// two workers on its lock, the statements and the worker the guard refuses. What it saw is printed for the suite.
if ($lock) {
    require_once \dirname(__DIR__) . '/harness/SuiteWorker.php';
    $site = (string) Factory::getContainer()->get('config')->get('dbprefix');
    $run = IsolatedRun::start(docroot: $docroot, installed: true, word: 'zirlock', settings: []);
    $laid = $run->heldOrders();
    $run->siteTables();
    $ldb = $run->db;
    $rowsOf = static fn (string $table): int => (int) $ldb->setQuery('SELECT COUNT(*) FROM ' . $ldb->quoteName('#__' . $table))->loadResult();
    // Before the run makes a row: every table of people's or orders' data empty, the configuration the shop's.
    $withheld = array_values(array_filter($laid, static fn (string $table): bool => IsolatedRun::withheld($table)));
    $plugins = static fn (string $where): int => (int) $ldb->setQuery("SELECT COUNT(*) FROM `#__extensions` WHERE `type` = 'plugin' AND `folder` IN ('alfa-payments', 'alfa-shipments')" . $where)->loadResult();
    $said = [
        'prefix' => $ldb->getPrefix(),
        'people' => [array_values(array_diff(['users', 'alfa_user_info', 'alfa_orders', 'alfa_payments', 'alfa_shipments', 'alfa_payment_places'], $withheld)),
            array_filter(array_combine($withheld, array_map($rowsOf, $withheld)))],
        'plugin settings' => [$plugins('') > 0, $plugins(" AND `params` <> '{}'")],
        'configuration' => [$rowsOf('extensions') > 0, $rowsOf('languages') > 0, $rowsOf('usergroups') > 0, $rowsOf('alfa_currencies') > 0,
            (int) $ldb->setQuery("SELECT COUNT(*) FROM `#__extensions` WHERE `params` NOT IN ('', '{}')")->loadResult() > 0],
    ];
    // The template styles a page is rendered with: the run's as the shop's, read in SQL, the shop's on a connection of
    // the census's own, past the run's guard; read again at the end of the run's work.
    $styles = static fn (\Joomla\Database\DatabaseInterface $on, string $prefix): string => (string) json_encode($on->setQuery(
        "SELECT COUNT(*), COALESCE(BIT_XOR(CRC32(CONCAT_WS('|', id, template, client_id, home, params))), 0) FROM `{$prefix}template_styles`",
    )->loadRow());
    $shopStyles = BackgroundTables::second();
    $stylesBefore = $styles($shopStyles, $site);
    $said['template'] = [
        (int) $ldb->setQuery("SELECT COUNT(*) FROM `#__template_styles` WHERE client_id = 0 AND home = '1'")->loadResult() > 0,
        $styles($ldb, $ldb->getPrefix()) === $stylesBefore,
    ];
    // The runner's gates: shut in the run's slots, as the seam shuts them, and not in the shop's.
    $gates = 'name IN (' . implode(', ', array_map([$ldb, 'quote'], [\Alfa\Component\Alfa\Administrator\Service\Task\Runner::GATE_PAGE,
        \Alfa\Component\Alfa\Administrator\Service\Task\Runner::GATE_ENDPOINT, \Alfa\Component\Alfa\Administrator\Service\Task\Runner::GATE_API])) . ')';
    $shut = " AND lease_until = '9999-12-31 23:59:59.999'";
    // The run's upload folder and download store: its own, under the site's tmp, where a clean of the untracked files
    // finds none and the store's guard files land, though the run's runner rows recorded the shop's store.
    ir_application(\Joomla\CMS\Application\SiteApplication::class);
    $uploadRoot = \Alfa\Component\Alfa\Administrator\Helper\MediaHelper::getUploadRoot();
    $said['media'] = [
        $uploadRoot === rtrim(JPATH_ROOT, '/') . '/' . IsolatedRun::folderOf($ldb->getPrefix()), is_dir($uploadRoot),
        \Alfa\Component\Alfa\Administrator\Helper\MediaHelper::findUntrackedFiles(),
        \Alfa\Component\Alfa\Administrator\Service\Download\Storage::root() === IsolatedRun::downloadStore(), is_file(IsolatedRun::downloadStore() . '/.htaccess'),
    ];
    $said['gates'] = [
        (int) $ldb->setQuery("SELECT COUNT(*) FROM `#__alfa_task_slots` WHERE {$gates}")->loadResult() > 0,
        (int) $ldb->setQuery("SELECT COUNT(*) FROM `#__alfa_task_slots` WHERE {$gates}")->loadResult() === (int) $ldb->setQuery("SELECT COUNT(*) FROM `#__alfa_task_slots` WHERE {$gates}{$shut}")->loadResult(),
        (int) $shopStyles->setQuery("SELECT COUNT(*) FROM `{$site}alfa_task_slots` WHERE {$gates}{$shut}")->loadResult(),
    ];
    $ldb->setQuery('INSERT INTO `#__alfa_orders` (`id_currency`, `modified`, `created`) VALUES (0, UTC_TIMESTAMP(), UTC_TIMESTAMP())')->execute();
    $order = (int) $ldb->insertid();
    $workerFile = JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/RefundStartWorker.php';
    $said['order'] = $order > 0;

    try {
        $first = SuiteWorker::start(file: $workerFile, arguments: ['0']);
        $second = SuiteWorker::start(file: $workerFile, arguments: ['0']);
        $first->send(['op' => 'holdorder', 'order' => $order, 'seconds' => 2]);
        $held = $first->read();
        $second->send(['op' => 'holdorder', 'order' => $order, 'seconds' => 0]);
        // The second one's "held" comes once the first commits.
        $queued = $second->read();
        $heldAt = microtime(true);
        $released = $first->read();
        $second->read();
        $first->send(['op' => 'count', 'table' => $site . 'alfa_orders']);
        $counted = $first->read();
        // [IR10]: a message from a worker of the run.
        $first->send(['op' => 'mail', 'subject' => 'IR10 a worker of the run']);
        $workerMail = $first->read();
        $first->stop();
        $second->stop();
        $said['lock'] = [
            'first' => $held['phase'] ?? ($held['error'] ?? '?'),
            'second' => $queued['phase'] ?? ($queued['error'] ?? '?'),
            'asked while held' => (float) ($queued['t0'] ?? INF) < (float) ($released['t1'] ?? 0),
            'waited' => $heldAt - (float) ($queued['t0'] ?? $heldAt) >= 1.0,
        ];
        $said['worker statement'] = str_contains((string) ($counted['error'] ?? ''), 'isolated run refused') ? 'refused' : ($counted['outcome'] ?? '?');
        $said['worker mail'] = $workerMail['outcome'] ?? ($workerMail['error'] ?? '?');
    } catch (RuntimeException $e) {
        $said['lock'] = 'the workers did not start: ' . $e->getMessage();
    }

    try {
        $ldb->setQuery('SELECT COUNT(*) FROM ' . $ldb->quoteName($site . 'alfa_orders'))->loadResult();
        $said['statement'] = 'ran';
    } catch (RuntimeException $e) {
        $said['statement'] = str_contains($e->getMessage(), 'isolated run refused') ? 'refused' : $e->getMessage();
    }

    // The mutation: a worker that boots on the shop's tables, its environment without the run.
    $entry = (string) getenv(IsolatedRun::ENV);
    putenv(IsolatedRun::ENV);

    try {
        SuiteWorker::start(file: $workerFile, arguments: ['0'])->stop();
        $said['shop worker'] = 'started';
    } catch (RuntimeException $e) {
        $said['shop worker'] = str_contains($e->getMessage(), 'booted on the shop\'s tables, not on the run\'s: refused') ? 'refused' : $e->getMessage();
    } finally {
        putenv(IsolatedRun::ENV . '=' . $entry);
    }

    $said['refused'] = \count(IsolatedRun::refused());

    // [IR10]: a message from the run's own process, then what MailOff kept of the run's two.
    try {
        $mailer = Factory::getContainer()->get(\Joomla\CMS\Mail\MailerFactoryInterface::class)->createMailer();
        $mailer->addRecipient('test@easylogic.gr');
        $mailer->setSubject('IR10 the run\'s process');
        $mailer->setBody('isolated run');
        $said['process mail'] = $mailer->Send() === false ? 'not sent' : 'sent';
    } catch (\Joomla\CMS\Mail\Exception\MailDisabledException) {
        $said['process mail'] = 'refused';
    }

    $said['mail kept'] = array_map(static fn (string $line): string => (string) preg_replace('/, in .*$/', '', $line), MailOff::refused());
    // The run's orders after the arm: its own one alone.
    $said['orders'] = $rowsOf('alfa_orders');
    $said['template'][] = $styles($shopStyles, $site) === $stylesBefore;

    // [IR12]: REST requests of the run (ApiCallWorker adopts it): a currency one request makes, read back by the next,
    // in the run's table and never in the shop's (read on a connection of the census's own, past the run's guard).
    require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
    $refusedBefore = \count(IsolatedRun::refused());

    try {
        // The run's Super User and its token: the run's drop takes them (nothing to close on a run, ApiCall::close()).
        $api = ApiCall::open($ldb, (string) Factory::getContainer()->get('config')->get('secret'));
        $taken = array_map('strval', $ldb->setQuery('SELECT `code` FROM `#__alfa_currencies`')->loadColumn() ?: []);
        $numbers = array_map('intval', $ldb->setQuery('SELECT `number` FROM `#__alfa_currencies` WHERE `number` IS NOT NULL')->loadColumn() ?: []);

        do {
            $code = 'Q' . chr(random_int(65, 90)) . chr(random_int(65, 90));
        } while (\in_array($code, $taken, true));

        for ($number = 990; \in_array($number, $numbers, true) && $number > 900; $number--) {
        }

        $made = $api->request('POST', 'v1/alfa/currencies', ['name' => 'IR12 currency', 'code' => $code, 'number' => $number, 'symbol' => 'Q', 'state' => 0]);
        $read = $api->request('GET', 'v1/alfa/currencies/' . (int) ($made['json']['data']['id'] ?? 0));
        $shop = BackgroundTables::second();
        $said['rest'] = [
            'made' => [$made['status'], $made['isolated'] === $ldb->getPrefix()],
            'read' => [$read['status'], ($read['json']['data']['attributes']['code'] ?? null) === $code, $read['isolated'] === $ldb->getPrefix()],
            'in the run' => (int) $ldb->setQuery('SELECT COUNT(*) FROM `#__alfa_currencies` WHERE `code` = ' . $ldb->quote($code))->loadResult(),
            'in the shop' => (int) $shop->setQuery('SELECT COUNT(*) FROM ' . $shop->quoteName($site . 'alfa_currencies') . ' WHERE `code` = ' . $shop->quote($code))->loadResult(),
            'named outside' => \count(IsolatedRun::refused()) - $refusedBefore,
        ];
        $shop->disconnect();
    } catch (RuntimeException $e) {
        $said['rest'] = 'the requests did not complete: ' . $e->getMessage();
    }
    echo json_encode($said, JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok   {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES) . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES) . "\n";
};

echo "The isolated run's tables beside the shop's own\n" . str_repeat('=', 70) . "\n";

// The longest prefix a run makes: z and ten letters, six hex digits, _.
$prefix = 'zabcdefghij' . 'a1b2c3' . '_';
// Joomla's MySQL driver, never connected: it replaces #__ as it does on the site. Through the default seal's one way in,
// as every MySQL driver a suite makes (DefaultSeal::watched()).
$mysql = DefaultSeal::watched(new MysqliDriver(['prefix' => $prefix]));
$shop = DefaultSeal::watched(new MysqliDriver(['prefix' => 'jos_']));
$creates = array_values(array_filter(DatabaseDriver::splitSql((string) file_get_contents($installSql)), static fn (string $statement): bool => str_starts_with(trim($statement), 'CREATE TABLE IF NOT EXISTS `#__')));
$names = static function (string $sql): array {
    preg_match_all('/\bCONSTRAINT\s+`(\w+)`/i', $sql, $found);

    return $found[1];
};
$references = static function (string $sql): array {
    preg_match_all('/\bREFERENCES\s+`(\w+)`/i', $sql, $found);

    return $found[1];
};
$run = [];
$shops = [];
$kept = [];
$restored = [];

foreach ($creates as $statement) {
    $statement = rtrim(trim($statement), ';');
    $sent = $mysql->replacePrefix(IsolatedRun::ownConstraints(statement: $statement, prefix: $prefix));
    $run = [...$run, ...$names($sent)];
    $shops = [...$shops, ...$names($shop->replacePrefix($statement))];
    $kept = [...$kept, ...$references($sent)];
    $restored[] = str_replace(['CONSTRAINT `' . $prefix, $prefix], ['CONSTRAINT `', '#__'], $sent) === $statement;
}

// ── IR1 ─────────────────────────────────────────────────────────────────────
echo "IR1 the constraints of " . \count($creates) . " tables\n";
$check('[IR1] ★ each named constraint carries the run\'s prefix, none is one of the shop\'s, each is one of its own, within 64 characters',
    [
        \count($run) > 0 && \count($run) === \count($shops),
        array_values(array_filter($run, static fn (string $name): bool => !str_starts_with($name, $prefix))),
        array_values(array_intersect($run, $shops)),
        \count($run) === \count(array_unique($run)),
        array_values(array_filter($run, static fn (string $name): bool => \strlen($name) > 64)),
    ],
    [true, [], [], true, []]);
$check('[IR1] every foreign key is kept, referencing the run\'s own tables', [\count($kept) >= \count($run), array_values(array_filter($kept, static fn (string $table): bool => !str_starts_with($table, $prefix)))], [true, []]);
$check('[IR1] the install SQL\'s named constraints are those the run names: the cart\'s coupons, the price index\'s three, the provenance\'s and the rule shares\'',
    array_map(static fn (string $name): string => substr($name, \strlen($prefix)), $run),
    ['fk_cart_coupons_cart', 'fk_price_index_item', 'fk_price_index_context', 'fk_price_index_discounts_row', 'fk_provenance_order_item', 'fk_rule_share_order_item']);

// ── IR2 ─────────────────────────────────────────────────────────────────────
echo "IR2 nothing else changes\n";
$check('[IR2] without the run\'s prefix, each statement is the install SQL\'s own', array_unique($restored), [true]);

// ── IR3 ─────────────────────────────────────────────────────────────────────
echo "IR3 the drop order\n";
$graph = [];

foreach ($creates as $statement) {
    preg_match('/^CREATE TABLE IF NOT EXISTS `#__(\w+)`/', trim($statement), $made);

    preg_match_all('/\bREFERENCES\s+`#__(\w+)`/i', $statement, $parents);

    foreach ($parents[1] as $parent) {
        $graph[] = [$made[1], $parent];
    }
}

$tables = array_map(static fn (string $statement): string => preg_match('/`#__(\w+)`/', $statement, $made) === 1 ? $made[1] : '', $creates);
// The tables as a listing could give them: each parent first.
$listed = [...array_column($graph, 1), ...$tables];
$order = IsolatedRun::dropOrder(tables: $listed, references: $graph);
$position = array_flip($order);
$check('[IR3] ★ every table of the install SQL once, each before every table it references, whatever the listing\'s order', [
    \count($graph) > 0, \count($order) === \count(array_unique($listed)),
    array_values(array_filter($graph, static fn (array $edge): bool => $edge[0] !== $edge[1] && $position[$edge[0]] > $position[$edge[1]])),
], [true, true, []]);
$check('[IR3] a chain child first, a table referencing itself and one referencing nothing at once, a ring last', [
    IsolatedRun::dropOrder(tables: ['parent', 'child', 'grandchild', 'itself', 'alone'], references: [['child', 'parent'], ['grandchild', 'child'], ['itself', 'itself']]),
    IsolatedRun::dropOrder(tables: ['a', 'b', 'alone'], references: [['a', 'b'], ['b', 'a']]),
], [['grandchild', 'itself', 'alone', 'child', 'parent'], ['alone', 'a', 'b']]);

// ── IR4 ─────────────────────────────────────────────────────────────────────
echo "IR4 a run on a site's MySQL ends with nothing of its own left\n";
$site = $installed ? IsolatedRun::start(docroot: $docroot, installed: true, word: 'zirsuite', settings: []) : null;

if ($site === null || !$site->onSite) {
    echo "  SKIP [IR4] the run's end on MySQL needs a site: run the installed copy\n";
} else {
    $ends = [];

    foreach (['ends', 'dies'] as $how) {
        $process = proc_open([PHP_BINARY, __FILE__, 'child=' . $how], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
        $said = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $held = ir_answer($said) ?: [];
        $left = array_values(array_filter($site->db->getTableList(), static fn (string $table): bool => ($held['prefix'] ?? '') !== '' && str_starts_with($table, $held['prefix'])));
        $left = [...$left, ...array_filter([$docroot . '/' . IsolatedRun::folderOf((string) ($held['prefix'] ?? 'none_')), (string) ($held['store'] ?? '')], 'is_dir')];
        $ends[$how] = [$code === 0, $held['coupons'] ?? null, $held['extensions'] ?? 'absent', $held['items'] ?? null, $left,
            $held['component'] ?? 'absent', $held['upload'] ?? 'absent', IsolatedRun::folderOf((string) ($held['prefix'] ?? 'none_')), (string) ($held['store'] ?? ''),
            $held['stored'] ?? 'absent'];

        if (($held['prefix'] ?? '') === '') {
            echo '    the run of ' . $how . ' said: ' . substr(trim($said . ' ' . $errors), 0, 400) . "\n";
        }
    }

    $want = static fn (bool $ended): array => [$ended, 1, 0, false, [],
        ['media_save_location' => $ends[$ended ? 'ends' : 'dies'][7], 'downloads_storage_path' => $ends[$ended ? 'ends' : 'dies'][8]], [true, true, []],
        $ends[$ended ? 'ends' : 'dies'][7], $ends[$ended ? 'ends' : 'dies'][8], [true, true]];
    $check('[IR4] ★ ended, and stopped by an error: the coupon held in the run, Joomla\'s extensions there empty but the component\'s own row, its settings the run\'s upload folder and download store alone, which the media code and the store take (its guard files there), where no file is one no row names (never the shop\'s folders); no product table of the component it did not make, no table and no folder of the run left', $ends, [
        'ends' => $want(true),
        'dies' => $want(false),
    ]);
}

// ── IR5 ─────────────────────────────────────────────────────────────────────
echo "IR5 two processes of a run on one order's lock, and the guard\n";
// What [IR5]'s run saw of its mail, judged by [IR10].
$mailSaw = [];
// What [IR5]'s run saw of its REST requests, judged by [IR12].
$restSaw = null;

if ($site === null || !$site->onSite) {
    echo "  SKIP [IR5] the run's processes on MySQL need a site: run the installed copy\n";
} else {
    $process = proc_open([PHP_BINARY, __FILE__, 'lock=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    $saw = ir_answer($said) ?: [];
    $left = array_values(array_filter($site->db->getTableList(), static fn (string $table): bool => ($saw['prefix'] ?? '') !== '' && str_starts_with($table, $saw['prefix'])));
    // The run's upload folder is gone with it.
    $left = [...$left, ...array_filter([$docroot . '/' . IsolatedRun::folderOf((string) ($saw['prefix'] ?? 'none_')), $docroot . '/' . IsolatedRun::folderOf((string) ($saw['prefix'] ?? 'none_'), 'downloads')], 'is_dir')];

    if (($saw['prefix'] ?? '') === '') {
        echo '    the run said: ' . substr(trim($said . ' ' . $errors), 0, 600) . "\n";
    }

    unset($saw['prefix']);
    $mailSaw = ['worker' => $saw['worker mail'] ?? null, 'process' => $saw['process mail'] ?? null, 'kept' => $saw['mail kept'] ?? null];
    $restSaw = $saw['rest'] ?? null;
    unset($saw['worker mail'], $saw['process mail'], $saw['mail kept'], $saw['rest']);
    $check('[IR5] ★ no table of people\'s or orders\' data held a row the run did not make, no row of the run\'s payment and shipping methods and no setting of a payment or shipping plugin came from the shop, the rest of the configuration came with the shop\'s rows; the second worker queued behind the first one\'s lock on the run\'s order; the shop\'s orders named in the run\'s process and in a worker refused, both counted; a worker on the shop\'s tables refused; no table of the run left',
        [$code, $saw, $left],
        [0, [
            'people' => [[], []],
            'plugin settings' => [true, 0],
            'configuration' => [true, true, true, true, true],
            'template' => [true, true, true],
            'media' => [true, true, [], true, true],
            'gates' => [true, true, 0],
            'order' => true,
            'lock' => ['first' => 'held', 'second' => 'held', 'asked while held' => true, 'waited' => true],
            'worker statement' => 'refused',
            'statement' => 'refused',
            'shop worker' => 'refused',
            'refused' => 2,
            'orders' => 1,
        ], []]);
}

// ── IR12 ────────────────────────────────────────────────────────────────────
echo "IR12 a REST request of the run is on the run's tables\n";

if ($site === null || !$site->onSite) {
    echo "  SKIP [IR12] a REST request of a run on MySQL needs a site: run the installed copy\n";
} else {
    $check('[IR12] ★ a currency one request of the run made is read by the next, each answer on the run\'s prefix; it is in the run\'s table, not in the shop\'s, and no request named a table outside the run', $restSaw, [
        'made' => [201, true], 'read' => [200, true, true], 'in the run' => 1, 'in the shop' => 0, 'named outside' => 0,
    ]);
}

// ── IR6 ─────────────────────────────────────────────────────────────────────
echo "IR6 a shop table laid in the run\n";
$shopCreate = "CREATE TABLE `jos_alfa_cart_coupons` (\n  `id_cart` int(11) unsigned NOT NULL,\n  `code` varchar(64) NOT NULL DEFAULT 'jos_alfa_cart',\n"
    . "  KEY `idx_cart` (`id_cart`),\n  CONSTRAINT `fk_cart_coupons_cart` FOREIGN KEY (`id_cart`) REFERENCES `jos_alfa_cart` (`id`) ON DELETE CASCADE\n"
    . ") ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
$laid = $mysql->replacePrefix(IsolatedRun::laid(statement: $shopCreate, site: 'jos_', run: $prefix));
$check('[IR6] the table, the table its key references and the key\'s name under the run\'s prefix; the shop\'s default value, the key and the options as they were',
    $laid,
    str_replace(['CREATE TABLE `jos_', 'REFERENCES `jos_', 'CONSTRAINT `'], ['CREATE TABLE `' . $prefix, 'REFERENCES `' . $prefix, 'CONSTRAINT `' . $prefix], $shopCreate));

// ── IR7 ─────────────────────────────────────────────────────────────────────
echo "IR7 the guard's reading of a statement\n";
$shopTables = ['jos_alfa_orders' => true, 'jos_users' => true];
$check('[IR7] ★ a table named as written, in backquotes, in another case, as a whole string; a string that only holds a name, a column, the run\'s own table: none', [
    IsolatedRun::outside(sql: 'SELECT COUNT(*) FROM jos_alfa_orders', tables: $shopTables),
    IsolatedRun::outside(sql: 'UPDATE `jos_alfa_orders` o JOIN JOS_USERS u ON u.id = o.id_user SET o.note = 1', tables: $shopTables),
    IsolatedRun::outside(sql: "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_NAME = 'jos_users'", tables: $shopTables),
    IsolatedRun::outside(sql: "SELECT * FROM `{$prefix}alfa_orders` WHERE note = 'it''s jos_alfa_orders' AND email = \"x\\\" jos_users\"", tables: $shopTables),
    IsolatedRun::outside(sql: "SELECT jos_alfa_orders_total FROM `{$prefix}jos_users`", tables: $shopTables),
], [['jos_alfa_orders'], ['jos_alfa_orders', 'jos_users'], ['jos_users'], [], []]);

// ── IR8 ─────────────────────────────────────────────────────────────────────
echo "IR8 what a killed run left, dropped by the next run of its word\n";

if ($site === null || !$site->onSite) {
    echo "  SKIP [IR8] a killed run's tables on MySQL need a site: run the installed copy\n";
} else {
    // Every table but a run's: the shop's.
    $shop = static fn (): array => array_values(array_filter($site->db->getTableList(), static fn (string $table): bool => preg_match('/^z[a-z]{2,10}[0-9a-f]{6}_/', $table) !== 1));
    $shopBefore = $shop();
    $plant = proc_open([PHP_BINARY, __FILE__, 'plant=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
    $planted = json_decode(trim((string) fgets($pipes[1])), true)['tables'] ?? [];
    proc_terminate($plant, 9);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($plant);
    $standing = array_values(array_filter($site->db->getTableList(), static fn (string $table): bool => \in_array($table, $planted, true)));
    sort($standing);
    $sweep = proc_open([PHP_BINARY, __FILE__, 'sweep=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
    $swept = json_decode(trim((string) fgets($pipes[1])), true)['swept'] ?? null;
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($sweep);
    sort($planted);
    \is_array($swept) && sort($swept);
    $check('[IR8] ★ the killed run\'s two tables stood after it; the next run of its word dropped them and named them; no table of the shop\'s went or came',
        [\count($planted), $standing === $planted, $swept === $planted, array_values(array_filter($site->db->getTableList(), static fn (string $table): bool => \in_array($table, $planted, true))), $shop() === $shopBefore],
        [2, true, true, [], true]);
}

// ── IR9 ─────────────────────────────────────────────────────────────────────
echo "IR9 what a run lays empty, and what with the shop's rows\n";
$people = ['users', 'user_usergroup_map', 'action_logs', 'alfa_user_info', 'alfa_users', 'alfa_orders', 'alfa_order_items', 'alfa_order_payments',
    'alfa_order_disputes', 'alfa_order_activity_log', 'alfa_cart', 'alfa_cart_items', 'alfa_cart_item_fields', 'alfa_cart_coupons', 'alfa_documents',
    'alfa_document_items', 'alfa_document_taxes', 'alfa_customer_credit_accounts', 'alfa_customer_credit_transactions', 'alfa_payment_references',
    'alfa_refund_report_outcomes', 'alfa_action_once', 'alfa_payments_standard_logs', 'alfa_inventory_reservations', 'alfa_inventory_movements',
    'alfa_inventory_line_provenance', 'alfa_payments', 'alfa_payments_en_gb', 'alfa_payment_places', 'alfa_payment_usergroups', 'alfa_payment_fee_taxes',
    'alfa_payment_shipments', 'alfa_shipments', 'alfa_shipments_el_gr', 'alfa_shipment_places', 'alfa_shipment_taxes', 'alfa_shipment_excluded_categories',
    'alfa_items_shipments'];
$configuration = ['languages', 'extensions', 'assets', 'usergroups', 'viewlevels', 'template_styles', 'alfa_currencies', 'alfa_form_fields', 'alfa_form_fields_en_gb',
    'alfa_form_field_groups', 'alfa_orders_statuses', 'alfa_orders_statuses_en_gb', 'alfa_orderstatus_recipients', 'alfa_document_types', 'alfa_document_series', 'alfa_places', 'alfa_places_tree',
    'alfa_items', 'alfa_items_prices', 'alfa_item_fields', 'alfa_categories', 'alfa_inventory_stock', 'alfa_cart_rules', 'alfa_cart_rule_conditions',
    'alfa_taxes', 'alfa_tax_places', 'alfa_discounts', 'alfa_discount_usergroups', 'alfa_work_declarations'];
$check('[IR9] ★ no table of people\'s or orders\' data, of the methods or of their scopes comes with the shop\'s rows, every table of the configuration does; a table neither names (the API keys, the outbound feed\'s listeners, the runner\'s queue and its outbox, the products\' pictures) is laid empty; the payment and shipping plugins\' settings are taken blank, every other column and extension as it is', [
    array_values(array_filter($people, static fn (string $table): bool => IsolatedRun::copied($table) || !IsolatedRun::withheld($table))),
    array_values(array_filter($configuration, static fn (string $table): bool => !IsolatedRun::copied($table))),
    [IsolatedRun::copied('alfa_api_keys'), IsolatedRun::copied('alfa_outbound_consumers'), IsolatedRun::copied('alfa_tasks'), IsolatedRun::copied('alfa_inventory_effect_outbox'), IsolatedRun::copied('alfa_media')],
    ProcessSeam::selected(table: 'extensions', columns: ['extension_id', 'folder', 'params']),
    ProcessSeam::selected(table: 'alfa_currencies', columns: ['id', 'params']),
], [[], [], [false, false, false, false, false],
    "`extension_id`, `folder`, CASE WHEN `type` = 'plugin' AND `folder` IN ('alfa-payments', 'alfa-shipments') THEN '{}' ELSE `params` END",
    '`id`, `params`']);

/**
 * Whether this PHP's SQLite lacks what a run in memory needs (IsolatedRun::sqliteLacks(), by its version): the arm is not
 * measured here, and says the version found and what it lacks (a site's PHP may carry an older SQLite). Read by the
 * version alone, never from what a process said.
 */
$sqlite = class_exists(\PDO::class) && \in_array('sqlite', \PDO::getAvailableDrivers(), true)
    ? (string) (new \PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn() : '';
$noMemory = static function (string $arm) use ($sqlite): bool {
    $lacks = $sqlite === '' ? ["PHP's pdo_sqlite"] : IsolatedRun::sqliteLacks(version: $sqlite);

    if ($lacks === []) {
        return false;
    }

    echo "  SKIP {$arm} a run in memory: this PHP's SQLite " . ($sqlite !== '' ? $sqlite : 'none') . ' lacks ' . implode(' and ', $lacks) . ": not measured here\n";

    return true;
};

// ── IR10 ────────────────────────────────────────────────────────────────────
echo "IR10 no process of a run reaches the mailer\n";
$process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'mail=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
$said = (string) stream_get_contents($pipes[1]);
$errors = (string) stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$code = proc_close($process);
$inMemory = ir_answer($said) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
$inMemory['kept'] = array_map(static fn (string $line): string => (string) preg_replace('/, in .*$/', '', $line), (array) ($inMemory['kept'] ?? []));
if (!$noMemory('[IR10] in memory')) {
    $check('[IR10] ★ in a run in memory, a message sent through the container\'s mailer is refused by MailOff\'s stand-in as Joomla refuses with mail off, and MailOff names it',
        [$code, $inMemory],
        [0, ['mailer' => 'MailOffMail', 'outcome' => 'refused', 'kept' => ['a message refused, mail being off: \'IR10 the run\'s process\' to 1 recipients']]]);
}

if ($site === null || !$site->onSite) {
    echo "  SKIP [IR10] a worker's message needs a site: run the installed copy\n";
} else {
    $check('[IR10] ★ on a site, in [IR5]\'s run: a worker\'s message and the run\'s process\'s are each refused, and MailOff names both, from the run\'s log folder', $mailSaw, [
        'worker' => 'refused',
        'process' => 'refused',
        'kept' => ['a message refused, mail being off: \'IR10 a worker of the run\' to 1 recipients', 'a message refused, mail being off: \'IR10 the run\'s process\' to 1 recipients'],
    ]);
}

// ── IR11 ────────────────────────────────────────────────────────────────────
echo "IR11 the run's end comes last, in the run's own process\n";
$probe = sys_get_temp_dir() . '/zirend-probe-' . bin2hex(random_bytes(3));
$process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'end=' . $probe], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
$said = (string) stream_get_contents($pipes[1]);
$errors = (string) stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$code = proc_close($process);
$ended = ir_answer($said) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
$helper = json_decode((string) @file_get_contents($probe), true);
@unlink($probe);
if (!$noMemory('[IR11]')) {
    $check('[IR11] ★ a helper\'s own end, queued one level deep, still found the run\'s log folder; a process forked from the run\'s ended with its shutdown functions and left it; the run\'s process ended and it is gone',
        [$code, $helper, $ended['forked'] ?? $ended, $ended['after fork'] ?? null, isset($ended['log']) && is_dir((string) $ended['log'])],
        [0, ['helper' => true], true, true, false]);
}

// ── IR13 ────────────────────────────────────────────────────────────────────
echo "IR13 a process of a run keeps its cache and its log lines to itself\n";
$process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'own=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
$said = (string) stream_get_contents($pipes[1]);
$errors = (string) stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$code = proc_close($process);
$own = ir_answer($said) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
if (!$noMemory('[IR13]')) {
    $check('[IR13] ★ caching off, the cache in a folder of the process\'s own in the system\'s temporary folder, the seam\'s, gone once the process ended; the log lines in the run\'s folder, not the site\'s', [
        $code, $own['caching'] ?? $own, $own['handler'] ?? null, ($own['cache'] ?? '') !== '' && ($own['cache'] ?? '') === ($own['folder'] ?? null),
        str_starts_with((string) ($own['cache'] ?? ''), rtrim(sys_get_temp_dir(), '/') . '/alfa-process-seam-cache-'), isset($own['cache']) && !file_exists((string) $own['cache']),
        str_contains(basename((string) ($own['log'] ?? '')), 'zirown'), str_starts_with((string) ($own['log'] ?? ''), rtrim(sys_get_temp_dir(), '/') . '/'),
    ], [0, 0, 'file', true, true, true, true, true]);
}

// ── IR14 ────────────────────────────────────────────────────────────────────
echo "IR14 a run's files are under folders of its own\n";
$process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'files=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
$said = (string) stream_get_contents($pipes[1]);
$errors = (string) stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$code = proc_close($process);
$files = ir_answer($said) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
if (!$noMemory('[IR14] in memory')) {
    $check('[IR14] ★ a run in memory: its upload folder and download store its own, taken by the media code and the store, before and after the suite sets Joomla\'s components through the run (its own settings kept), the store\'s guard files there; set past it, the root\'s images/commerce; both gone once the run ended', [
        $code, $files['at start'] ?? $files, $files['set'] ?? null, \count(array_filter((array) ($files['guarded'] ?? []))) === \count((array) ($files['guarded'] ?? [1])) && ($files['guarded'] ?? []) !== [],
        $files['past it'] ?? null, array_values(array_filter((array) ($files['folders'] ?? ['?']), 'file_exists')),
    ], [0, [true, true], [true, true, 30], true, true, []]);
}
// The suites that start a run, read in the repository or the installed copy: none sets Joomla's components but through
// IsolatedRun::components().
$past = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(\dirname(__DIR__), FilesystemIterator::SKIP_DOTS)) as $file) {
    $text = str_ends_with($file->getFilename(), '-suite.php') ? (string) file_get_contents($file->getPathname()) : '';

    if ($file->getPathname() !== __FILE__ && str_contains($text, 'IsolatedRun::start(') && preg_match("/ComponentHelper::class,\\s*'components'/", $text) === 1) {
        $past[] = substr($file->getPathname(), \strlen(\dirname(__DIR__)) + 1);
    }
}

sort($past);
$check('[IR14] ★ no suite that starts a run sets Joomla\'s components but through IsolatedRun::components()', $past, []);

// ── IR17 ────────────────────────────────────────────────────────────────────
echo "IR17 a run started by a suite's first lines\n";

if ($site === null || !$site->onSite) {
    echo "  SKIP [IR17] a run on the shop's orders needs a site: run the installed copy\n";
} else {
    $process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'early=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $early = ir_answer($said);

    if (!\is_array($early)) {
        echo '    the run said: ' . substr(trim($said . ' ' . $errors), 0, 600) . "\n";
    }

    $check('[IR17] ★ a run started before the application, nothing of the component\'s reachable yet, lays the shop\'s orders and shuts the runner\'s gates in its slots', [
        $early['reachable before'] ?? null, ($early['gates'] ?? 0) > 0, ($early['shut'] ?? -1) === ($early['gates'] ?? -2),
    ], [false, true, true]);
}

// ── IR19 ────────────────────────────────────────────────────────────────────
echo "IR19 a run whose process holds the seam's copies of its tables\n";

if ($site === null || !$site->onSite) {
    echo "  SKIP [IR19] a run's tables are dropped on a site: run the installed copy\n";
} else {
    $process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'copied=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $copiedSaw = ir_answer($said);

    if (!\is_array($copiedSaw)) {
        echo '    the run said: ' . substr(trim($said . ' ' . $errors), 0, 600) . "\n";
    }

    $copiedPrefix = (string) ($copiedSaw['prefix'] ?? '');
    $check('[IR19] ★ the run held the seam\'s copies, and once it ended no table of its prefix is left', [
        $copiedSaw['holds'] ?? null,
        $copiedPrefix !== '' ? array_values(array_filter($site->db->getTableList(), static fn (string $table): bool => str_starts_with($table, $copiedPrefix))) : null,
    ], [true, []]);
}

// ── IR21 ────────────────────────────────────────────────────────────────────
echo "IR21 the numbers a run gives\n";

foreach (['memory' => !$noMemory('[IR21]'), 'site' => $site !== null && $site->onSite] as $where => $runs) {
    if (!$runs) {
        echo $where === 'site' ? "  SKIP [IR21] a run beside a shop is on a site: run the installed copy\n" : '';

        continue;
    }

    $process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'numbers=' . $where], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $numbersSaw = ir_answer($said);

    if (!\is_array($numbersSaw)) {
        echo '    the run said: ' . substr(trim($said . ' ' . $errors), 0, 600) . "\n";
        $numbersSaw = [];
    }

    $base = (int) ($numbersSaw['base'] ?? 0);
    $tag = '[IR21] ★ ' . ($where === 'site' ? 'on the site: ' : 'in memory: ');
    $check($tag . 'every table that numbers its own rows starts at the run\'s range, the number after its first id, but the one whose column is too small', [
        $base >= 1_900_000_000, \count($numbersSaw['starts'] ?? []) > 60, $numbersSaw['others'] ?? null,
    ], [true, true, $where === 'site' ? ['alfa_zir_small'] : []]);
    $check($tag . 'the first rows of a run are numbered from its range, and a row with a number of its own keeps it',
        $numbersSaw['made'] ?? null, array_fill_keys(['alfa_orders', 'alfa_items', ...($where === 'site' ? ['users'] : [])], [$base + 1, $base + 2, 1]));

    if ($where === 'site') {
        $check($tag . 'a row of the shop\'s naming its next user, order or product is not told as the run\'s; one naming the run\'s is', [$numbersSaw['shop names'] ?? null, $numbersSaw['run names'] ?? null], [[null, null, null], [true, true, true]]);
        $check('[IR21] a number column too small for the range is not widened: its rows go on from the shop\'s count', $numbersSaw['small'] ?? null, [1, 'smallint(6)']);
        echo '    number columns too small for the range among the site\'s own tables: ' . (isset($numbersSaw['shop small']) ? implode(', ', $numbersSaw['shop small']) ?: 'none' : 'not read') . "\n";
        $check('[IR21] a process of the run is on its range, and the seam\'s copies of the run\'s tables number from one above it', [$numbersSaw['process'] ?? null, $numbersSaw['copy'] ?? null], [true, [true, true]]);
    }
}

// ── IR18 ────────────────────────────────────────────────────────────────────
echo "IR18 a run whose extensions table is a suite's own\n";

if ($site === null || !$site->onSite) {
    echo "  SKIP [IR18] the component's row of a run is laid on a site: run the installed copy\n";
} else {
    $process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'narrow=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $narrowSaw = ir_answer($said);

    if (!\is_array($narrowSaw)) {
        echo '    the run said: ' . substr(trim($said . ' ' . $errors), 0, 600) . "\n";
    }

    $check('[IR18] ★ the component\'s row laid in a narrower extensions table, its settings naming the run\'s upload folder and store', [
        $narrowSaw['upload'] ?? null, $narrowSaw['store'] ?? null,
    ], [true, true]);
}

// ── IR16 ────────────────────────────────────────────────────────────────────
echo "IR16 a run leaves nothing however it ends\n";

if (!$noMemory('[IR16]')) {
    $endings = [];

    foreach (['its end' => ['end', null], 'an exit with a failure' => ['exit', null], 'an uncaught exception' => ['throw', null],
        'a shutdown function of the suite\'s that exits first' => ['shutdown-exit', null], 'SIGTERM' => ['wait', 15]] as $path => [$mode, $signal]) {
        if ($signal !== null && !\function_exists('pcntl_signal')) {
            continue;
        }

        $process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'ends=' . $mode], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
        $folders = json_decode(trim((string) fgets($pipes[1])), true);

        if ($signal !== null) {
            proc_terminate($process, $signal);
        }

        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $endings[$path] = \is_array($folders) && \count($folders) === 2 ? array_values(array_filter($folders, 'file_exists')) : 'the run said no folders';
    }

    $check('[IR16] ★ a run in memory leaves neither its upload folder nor its download store, whatever ends its process', $endings, array_fill_keys(array_keys($endings), []));
}

// ── IR15 ────────────────────────────────────────────────────────────────────
echo "IR15 what a run in memory needs of SQLite\n";
$check('[IR15] ★ read by the version alone: 3.23.1 lacks UPSERT, 3.7.17 lacks pragma_table_info() and UPSERT, 3.24.0 and later lack nothing', [
    array_map(static fn (string $line): string => (string) strtok($line, ' '), IsolatedRun::sqliteLacks(version: '3.23.1')),
    array_map(static fn (string $line): string => (string) strtok($line, ' '), IsolatedRun::sqliteLacks(version: '3.7.17')),
    IsolatedRun::sqliteLacks(version: '3.24.0'), IsolatedRun::sqliteLacks(version: '3.46.1'),
], [['UPSERT'], ['pragma_table_info(),', 'UPSERT'], [], []]);

// ── IR20 ────────────────────────────────────────────────────────────────────
echo "IR20 a word of the wrong form fails the suite\n";
$process = proc_open([PHP_BINARY, __FILE__, 'joomla=' . $docroot, 'badword=1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $docroot);
$said = (string) stream_get_contents($pipes[1]);
stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$check('[IR20] ★ a word of the wrong form: exit 1 and a FAIL line naming the word, not exit 2', [proc_close($process), trim($said)], [1, "FAIL the run: The run's word zBad-Word is not z and two to ten lowercase letters."]);

echo "\nisolated run: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

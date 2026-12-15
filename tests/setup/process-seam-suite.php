<?php

/**
 * EVERY PROCESS OF A RUN READS AND WRITES THE RUN'S COPIES, AND THE SUITE READS WHAT EACH ONE WROTE.
 *
 * tests/harness/ProcessSeam.php holds copies of shop tables on a suite's connection; a process the suite starts holds
 * the same copies (adopt()), and what it writes to the runner's tables there, and to any table the suite holds and
 * names with readBack(), it says in its answer (runnerWrites()), which the suite holds in its own copy (carry()).
 * Build 78: every REST request of a suite holding the seam stopped before its application ran, the extensions' classes
 * not yet known where the request's process adopted the seam, and answered nothing; five suites went red at once.
 *
 *   [PS1] ★ a REST request (ApiCall) holds the suite's copies: the bell lists the notice the suite made there; the
 *         request's Mark read is in its answer, the suite holds it (carry()) and reads it in its copy, and the next
 *         request lists the notice as read; the shop's bells hold nothing of the run's
 *   [PS2] ★ a notice a process the suite starts raises (NotificationHelper::push()) is in that process's answer, and
 *         the suite, holding it, counts it in its copy; the shop's bells hold nothing of the run's, and no shop row
 *         changed (ProcessSeam::untouched())
 *   [PS6] ★ a table held beside the runner's is read back once the suite names it (readBack()): before, what a REST
 *         request writes there is not in its answer and carry() refuses it; after, a currency of the run's copy
 *         published over REST is in the answer, held, read published by the suite and by the next request, and moved to
 *         the trash and deleted over REST (the product deletes from the trash only) it is gone from the suite's copy too; the shop's currencies hold nothing of the run's, and no shop
 *         row changed
 *
 * What the product derives from a table a process holds is held with it (ProcessSeam::DERIVATIONS). The alignment of
 * the price contexts, which every save of a product, a price, a discount or a tax runs, drops every group set and
 * context it no longer reads as held, with their index rows: over a copy that took a membership away it would drop the
 * shop's own.
 *
 *   [PS3] ★ the map is the code's: every table the alignment's code names (PriceIndexSyncService from alignedContexts()
 *         through every method it calls, the lineage of a group PriceContext reads, PlaceTree, the users component's
 *         options) is one the map reads or writes, the runner's own rows, or the products (marked only on a shop with
 *         no prepared context); the map reads none the code does not name; every table a statement there writes is one
 *         the map writes, each statement read; every table whose rows hang on one it writes (a foreign key of the
 *         install SQL) is written with it, and the map writes nothing else
 *   [PS4] copies(): a copy of any table the derivation reads brings every table it writes; one it does not read brings
 *         nothing more than every copy holds (the runner's tables, Joomla's extensions and what the alignment writes
 *         from them, Joomla's first-use registries)
 *   [PS5] ★ every membership taken away in the copy of the user group map, then the alignment every save runs: the
 *         shop's group sets and price contexts are all still there (census connection; one the shop prepares meanwhile
 *         is printed, not counted), and no shop row changed; the alignment never runs over the copy unless every table
 *         it writes is held
 *
 * The shop's foreign keys hold in the copies, which the server gives none: the seam carries ON DELETE CASCADE. Build 79:
 * a rewrite of a product's index rows deleted the rows and left the rules beside them, which the shop's key takes with
 * them; the rules written again broke on their key, and the rewrite was left to the catalogue job (tax-scope TX6).
 *
 *   [PS7] ★ in the run's own rows of the copies: an index row removed takes its rule and leaves the other period's,
 *         and written again with its rule nothing breaks on the key; a context removed while a monitor of the suite's
 *         own stood in the seam's place takes its index rows and their rules once the seam's watch is back; no shop row
 *         changed and the watch was handed back (ProcessSeam::untouched())
 *
 * untouched() counts a change of a real row only when it is the run's (ProcessSeam's attribution): the shop's own work,
 * its runner among them, changes real rows while a suite runs and names no one (build 79: a bell of the shop's, raised
 * during a run). Every other change is shown as an ENV line naming the table, the row and the columns.
 *
 *   [PS8] ★ in a process on a run of its own tables (harness IsolatedRun), two claims in the run's one-time keys,
 *         written in the run's table before the table is held and changed there afterwards on another connection, as
 *         another process would: the one that names the run's user is counted, naming the table, the row, the column
 *         and why it is the run's; the one that names no one of the run is not counted and is shown as an ENV line
 *         naming the table, the row and the column. Nothing is written in the shop's tables: the claims are the run's,
 *         and the run's drop takes them
 *
 * That a row gone from a table the run holds is another writer's rests on a proof: every process of the run holds the
 * copies. A process the suite starts states what it holds (ProcessSeam::adoption()) and the suite checks it
 * (adopted()); a process that is no Joomla process may name no table the run holds (plain()).
 *   [PS9] ★ a run whose worker did not hold its copies (its ready line states nothing of them), and whose plain process
 *         is handed a statement on a table it holds: the worker does not start and the plain process is refused, each
 *         named with what it lacked, untouched() counts both, and the run ends failed; the run itself, a process of
 *         this suite, held the copies and stated it
 * A suite runs an operation under a monitor of its own with ProcessSeam::monitored(), which hands the seam's watch back
 * however the operation ends (build 80: order-line-edit and order-currency set theirs by hand and put none back, and
 * untouched() failed).
 *   [PS11] ★ an operation that throws under a suite's monitor runs under it, throws on, and leaves the watch in place;
 *          the same call without its finally loses the watch, and on the seam's own driver untouched() counts it
 * The product opens a connection of its own in one place, which no copy reaches (ProcessSeam::OWN_CONNECTIONS).
 *   [PS10] ★ the product's code opens a connection of its own in SchemaChange alone, which FormfieldModel alone uses,
 *          for the customers' details, the one table OWN_CONNECTIONS names; engage() refuses to hold it, naming what
 *          writes it there, and holds nothing; the code is read in the repository, the refusal anywhere
 * An arm that changes that table runs on a run of its own tables (harness IsolatedRun), where that connection takes the
 * run's prefix (checkout-field-save, checkout-field-delete).
 *
 * A suite whose work must reach no table of the shop's seals its process around that work (ProcessSeam::seal()): a
 * statement that would write a table the process holds no copy of, or lock rows of one, is refused before it runs.
 *   [PS13] ★ what a statement reaches is read off it: every table a statement that writes names (the one it writes
 *          and every one it reads under the write's locks: an INSERT ... SELECT's, a subquery's in its values, an
 *          UPDATE's joins and subqueries after its SET, a DELETE's after its WHERE), every table a statement that
 *          changes or locks one names, and a locking read's; a name inside a string is none; a plain read and a
 *          temporary table made LIKE another or dropped reach none, one made from a SELECT what it reads; a process
 *          that holds no copy cannot be sealed
 *   [PS14] ★ a sealed process: a write to a table it holds and to a temporary table of its own runs; a table made
 *          among the shop's (CREATE TABLE under the shop's prefix), a write to a table it does not hold, a locking read
 *          of one, a write to a table it holds that reads one (under the write's locks), and the same write under a
 *          monitor of its own are refused before they run, the shop's tables holding what they held, and untouched()
 *          counts each, naming the table. A process's own tables are under a run's prefix, never the shop's
 *   [PS15] ★ a process whose session nothing started seals itself, and its sealed work asks for the session first (a
 *          user state): it runs and untouched() counts nothing; the session's row is in the process's own copy of
 *          #__session (harness DefaultSeal), and the shop's #__session holds none of it
 *   [PS16] ★ a sealed process fills a cache group as the product's own caches do (caching asked for whatever the
 *          site's setting): the entry is kept in a folder of the process's own, in files, read back from there; the
 *          categories' cache the product keeps, made before the seam, is made again there; the group reaches none of
 *          the site's cache folders, and the process's folder is gone once it has ended
 *
 * Joomla's registries filled on the first use of a feature (BackgroundTables::FIRST_USE) are held with the runner's
 * tables, whole. Build 85, on the clean site: a sealed save fired the content event, Smart Search registered its content
 * types in finder_types, which no copy held, and the seal refused the insert (scope-guard, item-labels,
 * field-placement, page-section-records, featured).
 *   [PS17] ★ a sealed process on a site where no finder plugin registered its content type (the registry's copy
 *          emptied, as on a site laid fresh): the content event a save fires registers them, and one type of the run's
 *          own, in the copy; nothing is refused, the shop's registry holds what it held, and untouched() counts
 *          nothing; the same process with the registry taken out of its copies (the seam as it was) is refused the
 *          run's own type, and untouched() counts it, naming the table
 *
 * The receivers (alfa_outbound_consumers) are held empty with the runner's tables: a sealed suite that runs the
 * delivery job must never reach a receiver of the shop's, nor sign with its secret.
 *   [PS18] ★ in a process on a run of its own tables, a receiver in the run's table, as the shop's are (its secret
 *          sealed), then sealed: a change of the receiver's topic owes it nothing, the delivery job for it posts
 *          nothing, its copy of the receivers holds no row, and untouched() counts nothing; the same process with the
 *          receivers taken out of its copies (the seam as it was) owes it the change and posts it to the receiver (a
 *          stand-in that counts, never the network). Nothing is written in the shop's tables
 *
 * PS3, PS4, PS10 and PS13 read the code, the map and the statements; PS11 runs on a driver of its own anywhere, and on the seam's on a site.
 * Joomla's extensions are held with every first copy, the settings of the payment and shipping plugins blank
 * (ProcessSeam::BLANKED, which IsolatedRun's tables take blank too): an event the run's work defers never reaches a
 * gateway with the shop's keys.
 *   [PS19] ★ in a process on a run of its own tables, a payment plugin of the run's own in the run's extensions with
 *          settings (disabled, its files none), then the copies held: the copy holds that plugin's settings blank, and
 *          every payment and shipping plugin's; every other extension keeps its settings, as the run's rows hold them
 *          (the component's row takes the copies' own folders, [PS21]); the run's row keeps its settings; untouched()
 *          counts nothing. Nothing is written in the shop's tables
 *
 * The log lines of the run's processes are written in a folder of the seam's own, never in the site's log folder.
 *   [PS20] ★ a process that holds the copies writes its log lines in the seam's folder, and so does a process it
 *          starts that adopts them; the site's log folder holds neither line; the folder is gone once the process that
 *          made it ended
 *   [PS22] ★ what a connection may write is what it owns there (DefaultSeal::lets(), the one rule): the copy of
 *          #__session on the connection that made it, and not on another; every table of the run the process is on, on
 *          any connection; another table of the shop's, not (build 88: the seal refused a run's users, session and
 *          drop, and the shop's session row at the end)
 *   [PS21] ★ the copies have an upload folder and a download store of their own (harness OwnFolders), as a run has:
 *          made at the first engage under the site's tmp, named in the component's settings of the copy of the
 *          extensions; a sealed save of a product's image lands in the copies' folder, the shop's upload folder
 *          untouched; the folders are gone once the process ended
 *   [PS23] ★ a sealed process holds a table that numbers its rows itself (Joomla's users, as OwnShop does for the
 *          run's Super User): the hold runs, the copy counts as held when the seam sets its counter to the run's range,
 *          and untouched() counts nothing (build 89: the copy counted as held only after its counter was set, so the
 *          seal refused the seam's own step, ALTER TABLE ... AUTO_INCREMENT, in 34 suites)
 *   [PS24] ★ the copies' folders are the process's that made the copies: a process that adopts them and is killed
 *          mid-work (SIGKILL, as a suite ends its worker) leaves no folder, as it made none; a process whose sealed
 *          statement is refused, and which ends on that refusal (exit 255), leaves none of its own (builds 88 and 89: a
 *          refund worker that adopted the copies made a pair of its own, left behind when its suite killed it)
 *   [PS26] ★ every plugin of Joomla's own (ExtensionHelper's list) whose code acts on a record's save, change of state or
 *          delete is one the seam accounts for: what it writes (the action log, the custom fields' values) is held with
 *          every first copy, empty, what it reads under a write's locks (the custom fields) whole; every other one never
 *          acts on the component's records, with why (tags, versions and workflows: no table or service of the
 *          component is taggable, versioned or under a workflow). Builds 92 and 94: PS6's REST delete answered 409, then
 *          500, its log line and its fields' values refused
 *   [PS27] ★ what the product's own delete of a record writes beyond the families the kits hold is held with the
 *          record's table (DELETES), read from the delete's code: a currency's delete repoints the carts off it, a
 *          product's delete and its variants' remove the carts' lines and the back-in-stock requests of them (build
 *          95, PS6: the repoint refused in the REST delete, turned into a warning, the delete answered 204; build 102,
 *          item-payments: the requests refused in a product's delete)
 *   [PS25] ★ a sealed process whose session starts inside an operation under a monitor of the suite's own
 *          (monitored()): the session's row is written in the process's own copy of #__session, the operation runs,
 *          the shop's #__session holds none of it, and untouched() counts nothing (build 92: places-reads, the default
 *          seal's step not taken inside the operation, no copy made, the seam's seal refused the row)
 *
 * PS1, PS2, PS5, PS6, PS7, PS8, PS9, PS14, PS15, PS16, PS17, PS18, PS19, PS20, PS21, PS23, PS24 and PS25 run only on a site (the installed copy), where the seam has
 * MySQL; SKIP in the repository.
 *
 *   php tests/setup/process-seam-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/setup/process-seam-suite.php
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

$repository = \dirname(__DIR__, 2);
$installed = !is_dir($repository . '/administrator/src');

/**
 * A process's answer: the last of its lines of JSON, whatever the harness printed around it (build 93: OwnShop's
 * "fixture ids:" line came after PS8's answer, and the last line was read).
 *
 * @param list<string> $lines What it printed, line by line.
 */
function ps_answer(array $lines): mixed
{
    $json = array_values(array_filter($lines, static fn (string $line): bool => str_starts_with(trim($line), '{')));

    return $json === [] ? null : json_decode(trim((string) end($json)), true);
}

\define('_JEXEC', 1);

if ($installed) {
    \define('JPATH_BASE', getcwd());
    $_SERVER['HTTP_HOST'] = 'localhost';
    $_SERVER['REQUEST_URI'] = '/administrator/index.php';
    $_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

    require_once JPATH_BASE . '/includes/defines.php';
    require_once JPATH_BASE . '/includes/framework.php';
} else {
    $docroot = rtrim((string) ($options['joomla'] ?? ''), '/');

    if (!is_file($docroot . '/administrator/includes/defines.php')) {
        fwrite(STDERR, "Run with joomla=<docroot> from the repository: Joomla's classes are read.\n");
        exit(2);
    }

    \define('JPATH_BASE', $docroot . '/administrator');
    require $docroot . '/administrator/includes/defines.php';
    require JPATH_LIBRARIES . '/bootstrap.php';
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $repository . '/administrator/src');
    \JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $repository . '/site/src');
}

require_once \dirname(__DIR__) . '/harness/BackgroundTables.php';
require_once \dirname(__DIR__) . '/harness/ProcessSeam.php';
require_once \dirname(__DIR__) . '/harness/ApiCall.php';
require_once \dirname(__DIR__) . '/harness/SuiteWorker.php';

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretVault;
use Alfa\Component\Alfa\Administrator\Service\PriceIndexSyncService;
use Alfa\Component\Alfa\Site\Helper\CategoryHelper;
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceContext;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\QueryMonitorInterface;
use Joomla\Session\SessionInterface;

$db = null;
$app = null;

if ($installed) {
    $container = Factory::getContainer();
    $container->alias('session', 'session.cli')
        ->alias('JSession', 'session.cli')
        ->alias(Session::class, 'session.cli')
        ->alias(SessionInterface::class, 'session.cli');

    // [PS8]'s, [PS18]'s and [PS19]'s processes are on a run of their own tables (harness IsolatedRun), started before
    // anything reads the database: what they write before the seam holds a table is the run's, never the shop's.
    if (\in_array($options['child'] ?? '', ['claims', 'receivers', 'blanked'], true)) {
        require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
        require_once \dirname(__DIR__) . '/harness/OwnShop.php';
        // The component's tables and Joomla's configuration with the shop's rows first (the runner's tables the seam
        // holds, the assets' root a Super User of the run's own is made under; build 92: siteTables() alone laid them
        // empty or not at all), then Joomla's other tables.
        $isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zpsrun', settings: []);
        $isolated->heldOrders();
        $isolated->siteTables();
    }

    $app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
    Factory::$application = $app;
    $app->createExtensionNamespaceMap();
    $db = $container->get('DatabaseDriver');
}

// [PS2]'s process: it holds the suite's copies, raises one notice and answers what it wrote to the runner's tables.
// [PS22]'s process: the one rule (DefaultSeal::lets()) asked of two connections of the site's kind, never connected (the
// rule reads connections and names alone): one is the seam's and holds the session's copy, as the default seal makes it
// on Joomla's driver; then of the other, on a run.
if (($options['child'] ?? '') === 'lets') {
    require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';
    $connection = static fn (): DatabaseDriver => DefaultSeal::watched(new \Joomla\Database\Mysqli\MysqliDriver(['host' => '127.0.0.1', 'user' => 'none', 'password' => '', 'database' => 'none', 'prefix' => 'ps22_']));
    $ask = static fn (object $on, string ...$tables): array => array_combine($tables, array_map(static fn (string $table): bool => DefaultSeal::lets(connection: $on, table: $table), $tables));
    $site = $connection();
    $other = $connection();
    DefaultSeal::statement(connection: $site, sql: 'CREATE TEMPORARY TABLE `ps22_session` LIKE `ps22_zdefaultseal_session`');
    (new ReflectionProperty(ProcessSeam::class, 'db'))->setValue(null, $site);
    $onSite = $ask($site, 'ps22_session', 'ps22_users', 'ps22_alfa_items');
    $elsewhere = $ask($other, 'ps22_session');
    (new ReflectionProperty(IsolatedRun::class, 'run'))->setValue(null, ['prefix' => 'zpsrun000000_', 'site' => 'ps22_', 'log' => sys_get_temp_dir()]);
    $onRun = $ask($other, 'zpsrun000000_users', 'zpsrun000000_session', 'zpsrun000000_alfa_items', 'ps22_alfa_items');
    echo json_encode(['site' => $onSite, 'elsewhere' => $elsewhere, 'run' => $onRun]) . "\n";
    exit(0);
}

if (($options['child'] ?? '') === 'notice') {
    ProcessSeam::adopt($db);
    NotificationHelper::push((string) $options['key'], (string) $options['title'], ['severity' => 'info']);
    echo json_encode(['runner' => ProcessSeam::runnerWrites(), 'seam' => ProcessSeam::adoption()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

// [PS9]'s run: it holds the copies its parent hands it, then starts a worker that states nothing of them and hands a
// plain process a statement on a table it holds; it answers what each said, what untouched() showed and counted, and
// ends as a suite that failed when anything is counted.
if (($options['child'] ?? '') === 'stray') {
    ProcessSeam::adopt($db);
    $said = ['seam' => ProcessSeam::adoption()];
    $script = (string) tempnam(sys_get_temp_dir(), 'alfa-seam-stray-');
    file_put_contents($script, "<?php\necho json_encode(['ready' => true]), \"\\n\";\nfgets(STDIN);\n");

    try {
        SuiteWorker::start($script)->stop();
        $said['worker'] = 'started';
    } catch (\RuntimeException $e) {
        $said['worker'] = $e->getMessage();
    } finally {
        unlink($script);
    }

    try {
        ProcessSeam::plain('the plain process', 'SELECT id FROM `' . $db->getPrefix() . 'alfa_tasks` FOR UPDATE');
        $said['plain'] = 'started';
    } catch (\RuntimeException $e) {
        $said['plain'] = $e->getMessage();
    }

    ob_start();
    $said['counted'] = ProcessSeam::untouched();
    $said['shown'] = (string) ob_get_clean();
    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit($said['counted'] === [] ? 0 : 1);
}

// [PS14]'s process: it holds the runner's tables, seals itself, and tries a write to a table it holds, a temporary table
// of its own, a table made among the shop's, a write to a table it does not hold, a locking read of one, a write to a
// table it holds that reads one, and the same write under a monitor of its own; it answers what each did, what the
// shop's table held before and after (census connection), whether the table it tried to make is there, and what
// untouched() counted.
// [PS21]'s process: it holds the catalogue's copies and seals itself, makes a product of its own there and saves an
// image of it as the product form saves a dropped file; it answers where the media code and the store work, where the
// file is, and the copies' folders.
if (($options['child'] ?? '') === 'image') {
    require_once \dirname(__DIR__) . '/harness/HeldCatalogue.php';
    require_once \dirname(__DIR__) . '/harness/OwnProduct.php';
    HeldCatalogue::engage($db);
    ProcessSeam::seal();
    $said = [
        'folders' => [rtrim(JPATH_ROOT, '/') . '/' . OwnFolders::upload(), (string) OwnFolders::store()],
        'upload root' => \Alfa\Component\Alfa\Administrator\Helper\MediaHelper::getUploadRoot(),
        'store' => \Alfa\Component\Alfa\Administrator\Service\Download\Storage::root(),
    ];

    try {
        $item = OwnProduct::make(db: $db, tag: 'PSI' . strtoupper(bin2hex(random_bytes(3))));
        $png = (string) tempnam(sys_get_temp_dir(), 'ps21-');
        // One white pixel, a PNG the media code takes as an image.
        file_put_contents($png, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADElEQVR4nGP4//8/AAX+Av4N70a4AAAAAElFTkSuQmCC'));
        \Alfa\Component\Alfa\Administrator\Helper\MediaHelper::saveMedia(
            mediaData: ['new-0' => ['source' => 'blob:ps21', 'thumbnail' => '', 'alt' => '', 'type' => 'image', 'delete' => 0]],
            droppedMedia: [['name' => 'ps21.png', 'tmp_name' => $png, 'error' => 0]],
            itemId: $item,
            mediaOrigin: 'item',
        );
        @unlink($png);
        $path = (string) $db->setQuery('SELECT path FROM #__alfa_media WHERE item_id = ' . $item . ' ORDER BY id DESC', 0, 1)->loadResult();
        $said['file'] = $path === '' ? null : rtrim(JPATH_ROOT, '/') . '/' . ltrim($path, '/');
        $said['saved'] = $said['file'] !== null && is_file($said['file']);
    } catch (\Throwable $e) {
        $said['file'] = $e::class . ': ' . $e->getMessage();
        $said['saved'] = false;
    }

    ProcessSeam::unseal();
    echo json_encode($said, JSON_UNESCAPED_SLASHES), "\n";
    exit(0);
}

if (($options['child'] ?? '') === 'sealed') {
    $p = $db->getPrefix();
    $census = BackgroundTables::second();
    $real = static fn (): int => (int) $census->setQuery('SELECT COUNT(*) FROM ' . $census->quoteName($p . 'alfa_action_once'))->loadResult();
    $held = $real();
    ProcessSeam::engage($db);
    ProcessSeam::seal();
    $try = static function (string $sql) use ($db): string {
        try {
            $db->setQuery($sql)->execute();

            return 'ran';
        } catch (\RuntimeException $e) {
            return str_starts_with($e->getMessage(), 'a statement the seal refused, before it ran: it reaches ' . $db->getPrefix() . 'alfa_action_once,') ? 'refused' : 'failed: ' . $e->getMessage();
        }
    };
    $claim = 'INSERT INTO ' . $db->quoteName($p . 'alfa_action_once') . " (id_user, key_hash, claimed) VALUES (0, '" . str_repeat('0', 64) . "', UTC_TIMESTAMP())";
    $said = [
        'held' => $try('INSERT INTO ' . $db->quoteName($p . 'alfa_meta') . " (name, value) VALUES ('ps14.sealed', 'held')"),
        'temporary' => $try('CREATE TEMPORARY TABLE ' . $db->quoteName($p . 'alfa_ps14_scratch') . ' (id INT)') . ', '
            . $try('INSERT INTO ' . $db->quoteName($p . 'alfa_ps14_scratch') . ' (id) VALUES (1)'),
        'made' => (static function () use ($db, $p): string {
            try {
                $db->setQuery('CREATE TABLE ' . $db->quoteName($p . 'alfa_ps14_made' . getmypid()) . ' (id INT NOT NULL PRIMARY KEY) ENGINE=InnoDB')->execute();

                return 'ran';
            } catch (\RuntimeException $e) {
                return str_starts_with($e->getMessage(), 'a statement the seal refused, before it ran: it reaches ' . $p . 'alfa_ps14_made' . getmypid() . ',') ? 'refused' : 'failed: ' . $e->getMessage();
            }
        })(),
        'outside' => $try($claim),
        'locked' => $try('SELECT id_user FROM ' . $db->quoteName($p . 'alfa_action_once') . ' LIMIT 1 FOR UPDATE'),
        'read under a write' => $try('INSERT INTO ' . $db->quoteName($p . 'alfa_meta') . " (name, value) SELECT 'ps14.read', key_hash FROM "
            . $db->quoteName($p . 'alfa_action_once') . ' LIMIT 1'),
        'monitored' => ProcessSeam::monitored($db, new class () implements QueryMonitorInterface {
            /**
             * @param string     $sql         The statement.
             * @param array|null $boundParams Its bound values.
             */
            public function startQuery(string $sql, ?array $boundParams = null): void
            {
            }

            /**
             * The statement ran.
             */
            public function stopQuery(): void
            {
            }
        }, static fn (): string => $try($claim)),
    ];
    ProcessSeam::unseal();
    $said['real'] = [$held, $real()];
    $said['left'] = \count($census->setQuery('SHOW TABLES LIKE ' . $census->quote($p . 'alfa\\_ps14\\_made' . getmypid()))->loadColumn() ?: []);
    ob_start();
    $said['counted'] = ProcessSeam::untouched();
    ob_end_clean();
    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

// [PS24]'s processes. 'folders' holds the copies (its folders made), starts a process that adopts them, reads its
// ready line and kills it (SIGKILL), and answers the folders of the seam's word before and after; 'adopter' adopts the
// copies and says so, then waits to be killed; 'refused' holds the copies, says its folders, seals itself and ends on a
// refused write (exit 255).
if (\in_array($options['child'] ?? '', ['folders', 'adopter', 'refused'], true)) {
    $pairs = static fn (): array => array_map('basename', glob(JPATH_ROOT . '/tmp/' . ProcessSeam::FOLDERS . '[0-9a-f]*_media', GLOB_ONLYDIR) ?: []);

    if ($options['child'] === 'adopter') {
        ProcessSeam::adopt($db);
        echo json_encode(['ready' => true, 'seam' => ProcessSeam::adoption()['base'] > 0, 'folders' => $pairs()]), "\n";
        fflush(STDOUT);
        sleep(120);
        exit(0);
    }

    ProcessSeam::engage($db, 'alfa_meta');
    $own = basename((string) OwnFolders::upload());

    if ($options['child'] === 'refused') {
        echo json_encode(['own' => $own, 'made' => is_dir(JPATH_ROOT . '/' . OwnFolders::upload())]), "\n";
        fflush(STDOUT);
        ProcessSeam::seal();
        // Refused before it runs: the seal's RuntimeException ends the process, as a refusal did in build 89.
        $db->setQuery('UPDATE ' . $db->quoteName('#__viewlevels') . ' SET ' . $db->quoteName('title') . ' = ' . $db->quoteName('title') . ' WHERE 1 = 0')->execute();
        exit(0);
    }

    $before = $pairs();
    $adopter = proc_open([PHP_BINARY, __FILE__, 'child=adopter'], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']], $pipes, getcwd());
    $ready = [];

    if (\is_resource($adopter)) {
        stream_set_timeout($pipes[1], 120);
        $ready = json_decode(trim((string) fgets($pipes[1])), true) ?: [];
        proc_terminate($adopter, 9);
        fclose($pipes[1]);
        proc_close($adopter);
    }

    echo json_encode(['own' => $own, 'adopter' => $ready, 'made by the adopter' => array_values(array_diff($pairs(), $before))]), "\n";
    exit(0);
}

// [PS23]'s process: sealed, it holds Joomla's users, which numbers its rows itself, as OwnShop does for the run's Super
// User; a monitor of its own over the seam's sees, when the seam sets the copy's counter, whether the copy counts as
// held. It answers that, whether the hold ran, and what untouched() counted.
if (($options['child'] ?? '') === 'serial') {
    ProcessSeam::engage($db, 'alfa_meta');
    ProcessSeam::seal();
    $seam = $db->getMonitor();
    $looking = new class ($seam) implements QueryMonitorInterface {
        /** @var list<bool> Per counter set on the users' copy, whether the copy counted as held. */
        public array $held = [];

        public function __construct(private readonly ?QueryMonitorInterface $inner)
        {
        }

        /**
         * @param string     $sql         The statement.
         * @param array|null $boundParams Its bound values.
         */
        public function startQuery(string $sql, ?array $boundParams = null): void
        {
            if (preg_match('/^\s*ALTER\s+TABLE\s+`?\w*users`?\s+AUTO_INCREMENT\b/i', $sql) === 1) {
                $this->held[] = ProcessSeam::holds('users');
            }

            $this->inner?->startQuery($sql, $boundParams);
        }

        /**
         * The statement ran.
         */
        public function stopQuery(): void
        {
            $this->inner?->stopQuery();
        }
    };
    $db->setMonitor($looking);

    try {
        ProcessSeam::engage($db, 'users');
        $said = ['engaged' => 'ran'];
    } catch (\Throwable $e) {
        $said = ['engaged' => mb_substr($e->getMessage(), 0, 200)];
    } finally {
        $db->setMonitor($seam);
    }

    $said['held when numbered'] = $looking->held;
    ProcessSeam::unseal();
    ob_start();
    $said['counted'] = ProcessSeam::untouched();
    ob_end_clean();
    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

// [PS25]'s process: sealed, nothing has started its session; an operation under a monitor of its own (monitored()) asks
// for the session first. It answers what the operation did, its session's id and what untouched() counted.
if (($options['child'] ?? '') === 'monitoredsession') {
    ProcessSeam::engage($db);
    ProcessSeam::seal();
    $quietly = new class () implements QueryMonitorInterface {
        /**
         * @param string     $sql         The statement.
         * @param array|null $boundParams Its bound values.
         */
        public function startQuery(string $sql, ?array $boundParams = null): void
        {
        }

        /**
         * The statement ran.
         */
        public function stopQuery(): void
        {
        }
    };

    try {
        $said = ['work' => ProcessSeam::monitored($db, $quietly, static function () use ($app): string {
            $app->setUserState('com_alfa.ps25', 'monitored');

            return (string) $app->getUserState('com_alfa.ps25');
        })];
    } catch (\RuntimeException $e) {
        $said = ['work' => 'refused: ' . mb_substr($e->getMessage(), 0, 160)];
    }

    $said['id'] = $app->getSession()->isStarted() ? (string) $app->getSession()->getId() : '';
    ProcessSeam::unseal();
    ob_start();
    $said['counted'] = ProcessSeam::untouched();
    ob_end_clean();
    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

// [PS15]'s process: nothing has started its session when it seals itself; its sealed work then asks for the session (a
// user state) and must run. It answers whether the session was started before and after the seal, what the work did and
// what untouched() counted.
if (($options['child'] ?? '') === 'session') {
    $session = $app->getSession();
    $said = ['before' => $session->isStarted()];
    ProcessSeam::engage($db);
    $said['engaged'] = $session->isStarted();
    ProcessSeam::seal();

    try {
        $app->setUserState('com_alfa.ps15', 'sealed');
        $said['work'] = (string) $app->getUserState('com_alfa.ps15');
    } catch (\RuntimeException $e) {
        $said['work'] = 'refused: ' . mb_substr($e->getMessage(), 0, 160);
    }

    $said['id'] = $session->isStarted() ? (string) $session->getId() : '';
    ProcessSeam::unseal();
    ob_start();
    $said['counted'] = ProcessSeam::untouched();
    ob_end_clean();
    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

// [PS20]'s processes: one holds the copies and writes a log line, then starts one that adopts them and writes its own;
// each answers where its lines went. The site's log folder is read for the lines' words, never written.
if (\in_array($options['child'] ?? '', ['logs', 'logwriter'], true)) {
    $words = $options['child'] === 'logs' ? 'PS20 the holder ' . bin2hex(random_bytes(3)) : (string) ($options['words'] ?? '');

    if ($options['child'] === 'logs') {
        ProcessSeam::engage($db);
    } else {
        ProcessSeam::adopt($db);
    }

    \Joomla\CMS\Log\Log::addLogger(['text_file' => 'ps20.php'], \Joomla\CMS\Log\Log::ALL, ['ps20']);
    \Joomla\CMS\Log\Log::add($words, \Joomla\CMS\Log\Log::WARNING, 'ps20');
    $said = ['folder' => ProcessSeam::logFolder(), 'log_path' => (string) $app->get('log_path'), 'words' => $words];

    if ($options['child'] === 'logs') {
        $process = proc_open([PHP_BINARY, __FILE__, 'child=logwriter', 'words=PS20 the adopter ' . bin2hex(random_bytes(3))], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
        $out = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($out)) ?: [], static fn (string $line): bool => $line !== ''));
        $said['adopter'] = ps_answer($lines) ?: ['said' => substr(trim($out), 0, 300)];
        $file = ProcessSeam::logFolder() . '/ps20.php';
        $kept = is_file($file) ? (string) file_get_contents($file) : '';
        $site = JPATH_ADMINISTRATOR . '/logs/ps20.php';
        $siteKept = is_file($site) ? (string) file_get_contents($site) : '';
        $said['kept'] = [str_contains($kept, $words), str_contains($kept, (string) ($said['adopter']['words'] ?? '?'))];
        $said['site'] = [str_contains($siteKept, $words), str_contains($siteKept, (string) ($said['adopter']['words'] ?? '?'))];
    }

    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

// [PS19]'s process, on a run: a payment plugin of the run's own in the run's extensions with settings, disabled and with
// no files (on the census connection, which names the run's tables), then the copies held: it answers what its copy and
// the run's table hold of the plugins' settings, read in SQL, and what untouched() counted. The run's drop takes the row.
if (($options['child'] ?? '') === 'blanked') {
    $p = $db->getPrefix();
    $census = BackgroundTables::second();
    $extensions = $p . 'extensions';
    $element = 'ps19' . bin2hex(random_bytes(3));
    $settings = '{"key":"' . $element . '"}';
    $gateways = "`type` = 'plugin' AND `folder` IN ('alfa-payments', 'alfa-shipments')";
    $plugin = (object) [
        'package_id' => 0, 'name' => $element, 'type' => 'plugin', 'element' => $element, 'folder' => 'alfa-payments',
        'client_id' => 0, 'enabled' => 0, 'access' => 1, 'protected' => 0, 'locked' => 0,
        'manifest_cache' => '{}', 'params' => $settings, 'custom_data' => '', 'ordering' => 0, 'state' => 0,
    ];
    $census->insertObject('#__extensions', $plugin);
    // Every other extension but the component, whose row in the copy takes the copies' own folders (OwnFolders, [PS21]).
    $others = static fn (\Joomla\Database\DatabaseInterface $on): string => (string) json_encode($on->setQuery(
        "SELECT COUNT(*), COALESCE(BIT_XOR(CRC32(CONCAT_WS('|', extension_id, params))), 0) FROM " . $on->quoteName($extensions)
        . " WHERE NOT ({$gateways}) AND NOT (`type` = 'component' AND `element` = 'com_alfa')",
    )->loadRow());
    $said = [];

    try {
        ProcessSeam::engage($db);
        $said = [
            'copy' => (string) $db->setQuery('SELECT params FROM ' . $db->quoteName($extensions) . ' WHERE element = ' . $db->quote($element))->loadResult(),
            'gateways' => (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($extensions) . " WHERE {$gateways} AND params <> '{}'")->loadResult(),
            'others' => $others($db) === $others($census),
            'kept' => (string) $census->setQuery('SELECT params FROM ' . $census->quoteName($extensions) . ' WHERE element = ' . $census->quote($element))->loadResult() === $settings,
            'run' => str_starts_with($p, 'zpsrun'),
        ];
        ob_start();
        $said['counted'] = ProcessSeam::untouched();
        ob_end_clean();
    } catch (\Throwable $e) {
        $said['error'] = $e::class . ': ' . $e->getMessage();
    }

    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

// [PS8]'s process, on a run: two claims in the run's one-time keys written on the census connection (which names the
// run's tables) before the table is held, one naming the run's own Super User and one naming no one, then changed there
// as another process would. It answers the claims, what untouched() counted and what it showed. The run's drop takes them.
if (($options['child'] ?? '') === 'claims') {
    $p = $db->getPrefix();
    $census = BackgroundTables::second();
    $key = bin2hex(random_bytes(8));
    $claims = ['ours' => [OwnShop::superUser($db, 'process-seam PS8'), hash('sha256', $key . '-ours')], 'theirs' => [0, hash('sha256', $key . '-theirs')]];
    $claimed = static fn (int $later): string => gmdate('Y-m-d H:i:s', time() + $later);
    $said = ['claims' => $claims, 'run' => str_starts_with($p, 'zpsrun')];

    try {
        foreach ($claims as [$user, $hash]) {
            $claim = (object) ['id_user' => $user, 'key_hash' => $hash, 'claimed' => $claimed(0)];
            $census->insertObject('#__alfa_action_once', $claim);
        }

        ProcessSeam::engage($db, 'alfa_action_once');

        foreach ($claims as [$user, $hash]) {
            $census->setQuery("UPDATE `{$p}alfa_action_once` SET claimed = " . $census->quote($claimed(60)) . " WHERE id_user = {$user} AND key_hash = " . $census->quote($hash))->execute();
        }

        ob_start();

        try {
            $said['counted'] = ProcessSeam::untouched();
        } finally {
            $said['shown'] = array_values(array_filter(array_map(
                static fn (string $line): string => (string) preg_replace('/^\s*ENV\s+/', '', $line),
                preg_split('~\r\n|\r|\n~', (string) ob_get_clean()) ?: [],
            ), static fn (string $line): bool => $line !== ''));
        }
    } catch (\Throwable $e) {
        $said['error'] = $e::class . ': ' . $e->getMessage();
    }

    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

// [PS18]'s process, on a run: a receiver of the run's own in the run's table as a shop's receiver is (its secret sealed;
// on the census connection, which names the run's tables), then sealed: a change of the receiver's topic recorded, and
// the delivery job's run for it, its address vetted and posted to by stand-ins that count and never reach the network;
// with hold=0 the receivers are first taken out of its copies, as the seam was before it held them. It answers what it
// owed the receiver, what reached the stand-in, what its copy of the receivers holds and what untouched() counted. The
// run's drop takes the receiver.
if (($options['child'] ?? '') === 'receivers') {
    $p = $db->getPrefix();
    $census = BackgroundTables::second();
    $receivers = $p . 'alfa_outbound_consumers';
    $hold = ($options['hold'] ?? '1') === '1';
    $name = 'PS18 receiver ' . bin2hex(random_bytes(3));
    $made = (object) [
        'kind' => OutboundConsumers::KIND_WEBHOOK, 'name' => $name, 'url' => 'https://' . bin2hex(random_bytes(3)) . '.invalid/hook',
        'secret' => WebhookSecretVault::seal(secret: $name), 'topics' => OutboundTopics::ORDER_DISPUTE, 'state' => 1,
        'created' => gmdate('Y-m-d H:i:s'), 'modified' => gmdate('Y-m-d H:i:s'),
    ];
    $census->insertObject('#__alfa_outbound_consumers', $made, 'id');
    $receiver = (int) $made->id;
    $said = ['owed' => null, 'posted' => 0, 'job' => 'ran', 'run' => str_starts_with($p, 'zpsrun')];

    try {
        ProcessSeam::engage($db);

        if (!$hold) {
            $db->setQuery('DROP TEMPORARY TABLE ' . $db->quoteName($receivers))->execute();
            $tables = new \ReflectionProperty(ProcessSeam::class, 'tables');
            $tables->setValue(null, array_diff_key((array) $tables->getValue(), ['alfa_outbound_consumers' => true]));
        }

        $posted = 0;
        ProcessSeam::seal();

        try {
            \Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed::forget();
            \Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed::record(db: $db, topic: OutboundTopics::ORDER_DISPUTE, subjectId: 1_999_000_000 + random_int(0, 99_999), payload: '1:open');
            $said['owed'] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($p . 'alfa_outbound_deliveries') . ' WHERE consumer_id = ' . $receiver)->loadResult();
            (new \Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundDelivery(
                vet: static fn (string $url): array => ['host' => 'receiver.invalid', 'port' => 443, 'ip' => '192.0.2.1'],
                post: static function (string $url, array $vetted, string $body, array $headers) use (&$posted): array {
                    $posted++;

                    return ['status' => 200, 'body' => '', 'error' => '', 'retryAfter' => null];
                },
            ))->run(consumerId: $receiver);
        } catch (\Throwable $e) {
            $said['job'] = str_starts_with($e->getMessage(), 'a statement the seal refused, before it ran: it reaches ' . $receivers . ',') ? 'refused' : 'failed: ' . $e->getMessage();
        } finally {
            ProcessSeam::unseal();
        }

        $said['posted'] = $posted;
        $said['copy'] = $hold ? (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($receivers))->loadResult() : null;
        ob_start();
        $said['counted'] = ProcessSeam::untouched();
        ob_end_clean();
    } catch (\Throwable $e) {
        $said['error'] = $e::class . ': ' . $e->getMessage();
    }

    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

// [PS17]'s process: sealed, on a site where no finder plugin registered its content type (its copy of the registry
// emptied, as on a site laid fresh), it fires the content event a save fires and registers one type of the run's own,
// as a finder plugin of a new kind would; with hold=0 the registry is first taken out of its copies, as the seam was
// before it held Joomla's first-use registries. It answers what each did, what its copy holds, whether the shop's
// registry holds what it held (its checksum, on the census connection) and what untouched() counted.
if (($options['child'] ?? '') === 'firstuse') {
    $p = $db->getPrefix();
    $census = BackgroundTables::second();
    $registry = $p . 'finder_types';
    $sum = static fn (): string => (string) json_encode($census->setQuery(
        "SELECT COUNT(*), COALESCE(BIT_XOR(CRC32(CONCAT_WS('|', id, title, mime))), 0) FROM " . $census->quoteName($registry),
    )->loadRow());
    $before = $sum();
    $hold = ($options['hold'] ?? '1') === '1';
    ProcessSeam::engage($db);

    if ($hold) {
        $db->setQuery('DELETE FROM ' . $db->quoteName($registry))->execute();
    } else {
        $db->setQuery('DROP TEMPORARY TABLE ' . $db->quoteName($registry))->execute();
        $tables = new \ReflectionProperty(ProcessSeam::class, 'tables');
        $tables->setValue(null, array_diff_key((array) $tables->getValue(), ['finder_types' => true]));
    }

    $title = 'Alfa process seam ' . bin2hex(random_bytes(3));
    $refusal = 'a statement the seal refused, before it ran: it reaches ' . $registry . ',';
    $said = ['event' => 'ran', 'own' => 'ran'];
    ProcessSeam::seal();

    try {
        \Joomla\CMS\Plugin\PluginHelper::importPlugin('content', 'finder', true, $app->getDispatcher());
        $app->getDispatcher()->dispatch('onContentAfterSave', new \Joomla\CMS\Event\Model\AfterSaveEvent('onContentAfterSave', [
            'context' => 'com_alfa.item', 'subject' => new \stdClass(), 'isNew' => true, 'data' => [],
        ]));
    } catch (\Throwable $e) {
        $said['event'] = str_starts_with($e->getMessage(), $refusal) ? 'refused' : 'failed: ' . $e->getMessage();
    }

    try {
        \Joomla\Component\Finder\Administrator\Indexer\Helper::addContentType($title, '');
    } catch (\Throwable $e) {
        $said['own'] = str_starts_with($e->getMessage(), $refusal) ? 'refused' : 'failed: ' . $e->getMessage();
    }

    ProcessSeam::unseal();
    $said['copy'] = $hold ? (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($registry) . ' WHERE title = ' . $db->quote($title))->loadResult() : null;
    $said['shop'] = $before === $sum();
    ob_start();
    $said['counted'] = ProcessSeam::untouched();
    ob_end_clean();
    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
    exit(0);
}

// [PS16]'s process: the categories' cache the product keeps is made before the seam, as a page makes it; then, sealed,
// it fills a cache group of the run's own twice as the product's caches do (caching asked for whatever the site's
// setting). It answers where the site keeps its cache, where each cache is kept now, what the callback ran and what
// untouched() counted.
if (($options['child'] ?? '') === 'cache') {
    $group = (string) ($options['group'] ?? '');
    ComponentHelper::getParams('com_alfa')->set('cache_categories', 1);
    $categories = new \ReflectionMethod(CategoryHelper::class, 'getCacheController');
    $site = (string) $app->get('cache_path', JPATH_CACHE);
    $said = ['categories' => [($categories->invoke(null)?->options['cachebase'] ?? null) === $site]];
    ProcessSeam::engage($db);
    ProcessSeam::seal();
    $ran = 0;
    $callback = static function () use (&$ran): string {
        $ran++;

        return 'ps16';
    };
    $cache = Factory::getContainer()->get(CacheControllerFactoryInterface::class)
        ->createCacheController('callback', ['defaultgroup' => $group, 'lifetime' => 60, 'caching' => true]);
    $answers = [$cache->get($callback, [], 'ps16.entry'), $cache->get($callback, [], 'ps16.entry')];
    $own = ProcessSeam::cacheFolder();
    $said['categories'][] = ($categories->invoke(null)?->options['cachebase'] ?? null) === $own;
    $said += [
        'site' => $site,
        'folder' => $own,
        'kept' => [$own !== '' && $own !== $site, $cache->options['cachebase'] === $own, $cache->options['storage'], is_dir($own . '/' . $group)],
        'answers' => $answers,
        'ran' => $ran,
    ];
    ProcessSeam::unseal();
    ob_start();
    $said['counted'] = ProcessSeam::untouched();
    ob_end_clean();
    echo json_encode($said, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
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
    echo "  FAIL {$label}\n    got  " . json_encode($got, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        . "\n    want " . json_encode($want, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
};

echo "Every process of a run reads and writes the run's copies\n" . str_repeat('=', 70) . "\n";

// ── PS3 ─────────────────────────────────────────────────────────────────────
echo "PS3 the price contexts' map is the code's\n";
$derivation = ProcessSeam::DERIVATIONS['price contexts'];
$service = new \ReflectionClass(PriceIndexSyncService::class);
$constants = array_filter($service->getConstants(), static fn ($value): bool => \is_string($value) && str_starts_with($value, '#__'));

/** Each method's body in a file, by its name, without its comments: what the tokenizer reads as code and strings. */
$bodies = static function (string $file): array {
    $tokens = token_get_all((string) file_get_contents($file));
    $count = \count($tokens);
    $out = [];

    for ($i = 0; $i < $count; $i++) {
        if (!\is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
            continue;
        }

        $j = $i + 1;

        while ($j < $count && \is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
            $j++;
        }

        if ($j >= $count || !\is_array($tokens[$j]) || $tokens[$j][0] !== T_STRING) {
            continue;
        }

        $name = $tokens[$j][1];
        $k = $j;

        while ($k < $count && $tokens[$k] !== '{' && $tokens[$k] !== ';') {
            $k++;
        }

        if ($k >= $count || $tokens[$k] === ';') {
            continue;
        }

        $depth = 0;
        $text = '';

        for ($m = $k; $m < $count; $m++) {
            $token = $tokens[$m];

            if ($token === '{' || (\is_array($token) && \in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($token === '}') {
                $depth--;
            }

            if (!\is_array($token) || !\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $text .= \is_array($token) ? $token[1] : $token;
            }

            if ($depth === 0) {
                break;
            }
        }

        $out[$name] = $text;
        $i = $m;
    }

    return $out;
};

/** The tables a text names: '#__x' and the class's constants that hold one; a language table's stem left out. */
$tablesIn = static function (string $text) use ($constants): array {
    preg_match_all('/#__([a-z0-9_]+)/', $text, $named);
    preg_match_all('/self::([A-Z][A-Z_]*)\b/', $text, $named2);
    $tables = $named[1];

    foreach ($named2[1] as $constant) {
        if (isset($constants[$constant])) {
            $tables[] = substr($constants[$constant], 3);
        }
    }

    return array_values(array_unique(array_filter($tables, static fn (string $table): bool => !str_ends_with($table, '_'))));
};

$methods = $bodies((string) $service->getFileName());
$tree = [];
$todo = ['alignedContexts'];

while ($todo !== []) {
    $name = array_pop($todo);

    if (isset($tree[$name]) || !isset($methods[$name])) {
        continue;
    }

    $tree[$name] = $methods[$name];
    preg_match_all('/(?:\$this->|self::|static::)(\w+)\(/', $methods[$name], $called);
    array_push($todo, ...$called[1]);
}

$code = implode("\n", $tree);
$named = $tablesIn($code);

// The classes the alignment asks: what each reads is read by the alignment.
if (str_contains($code, 'PriceContext::groupLineages(')) {
    $named = [...$named, ...$tablesIn($bodies((string) (new \ReflectionClass(PriceContext::class))->getFileName())['groupLineages'] ?? '')];
}

if (str_contains($code, 'PlaceTree::')) {
    $named = [...$named, ...$tablesIn(implode("\n", $bodies((string) (new \ReflectionClass(PlaceTree::class))->getFileName())))];
}

if (str_contains($code, "ComponentHelper::getParams('com_users')")) {
    $named[] = 'extensions';
}

$named = array_values(array_unique($named));
$beside = ['alfa_meta', 'alfa_items'];

// What its statements write, each statement read: the table quoted after its verb, or the variable named so.
$written = [];
$unread = [];

foreach ($tree as $name => $body) {
    preg_match_all("/'(INSERT(?:\\s+IGNORE)?\\s+INTO|DELETE\\s+FROM|UPDATE|REPLACE\\s+INTO)\\s+'\\s*\\.\\s*([^\\n]{0,160})/", $body, $statements, PREG_SET_ORDER);

    foreach ($statements as [$all, $verb, $rest]) {
        if (preg_match("/^\\$[\\w>-]+->quoteName\\(\\s*(?:'#__(\\w+)'|self::(\\w+))\\s*\\)/", $rest, $quoted)) {
            $written[] = $quoted[1] !== '' ? $quoted[1] : substr((string) ($constants[$quoted[2]] ?? ''), 3);
        } elseif (preg_match('/^\\$(\\w+)\\b/', $rest, $variable)
            && preg_match('/\\$' . $variable[1] . "\\s*=\\s*\\$[\\w>-]+->quoteName\\(\\s*(?:'#__(\\w+)'|self::(\\w+))\\s*\\)/", $body, $assigned)) {
            $written[] = $assigned[1] !== '' ? $assigned[1] : substr((string) ($constants[$assigned[2]] ?? ''), 3);
        } else {
            $unread[] = $name . ': ' . $verb . ' ' . substr($rest, 0, 60);
        }
    }

    if (preg_match('/->(?:insert|update|delete)\\(|insertObject\\(|updateObject\\(/', $body)) {
        $unread[] = $name . ': a statement the query builder makes';
    }
}

$written = array_values(array_unique($written));

// The tables whose rows hang on one the map writes: a foreign key of the install SQL referencing it.
$installSql = (string) file_get_contents(is_file($repository . '/administrator/sql/install.mysql.utf8.sql')
    ? $repository . '/administrator/sql/install.mysql.utf8.sql' : $repository . '/sql/install.mysql.utf8.sql');
$hanging = [];

foreach (preg_split('/;\\s*\\n/', $installSql) as $statement) {
    if (preg_match('/CREATE TABLE IF NOT EXISTS `#__(\\w+)`/', $statement, $made) && preg_match_all('/REFERENCES\\s+`#__(\\w+)`/', $statement, $parents)) {
        if (array_intersect($parents[1], $derivation['writes']) !== []) {
            $hanging[] = $made[1];
        }
    }
}

$hanging = array_values(array_unique($hanging));
$map = [...$derivation['reads'], ...$derivation['writes']];
$check('[PS3] ★ every table the alignment\'s code names is one the map reads or writes, the runner\'s own rows or the products; the map reads none the code does not name', [
    \count($tree) > 10, array_values(array_diff($named, $map, $beside)), array_values(array_diff($derivation['reads'], $named)),
], [true, [], []]);
$check('[PS3] ★ every table a statement there writes is one the map writes, each statement read; every table hanging on one it writes is written with it, and the map writes nothing else', [
    \count($written) >= 3, array_values(array_diff($written, $derivation['writes'], ProcessSeam::RUNNER_WHOLE)), $unread,
    array_values(array_diff($hanging, $derivation['writes'])), array_values(array_diff($derivation['writes'], $written, $hanging)),
], [true, [], [], [], []]);

// ── PS4 ─────────────────────────────────────────────────────────────────────
echo "PS4 copies()\n";
$lacking = [];

foreach ($derivation['reads'] as $read) {
    $missing = array_values(array_diff($derivation['writes'], ProcessSeam::copies([$read])));

    if ($missing !== []) {
        $lacking[$read] = $missing;
    }
}

// Held with every first copy: the runner's tables, what Joomla's own plugins write and read on a record's save, change of
// state or delete (PS26), Joomla's extensions (their payment and shipping plugins' settings blank) and Joomla's
// first-use registries; the extensions are read by the alignment, so what it writes comes too.
$always = [...ProcessSeam::RUNNER_EMPTY, ...ProcessSeam::RUNNER_WHOLE, ...ProcessSeam::EVENTS_EMPTY, ...ProcessSeam::EVENTS_WHOLE, ...array_keys(ProcessSeam::BLANKED), ...array_keys(BackgroundTables::FIRST_USE), ...$derivation['writes']];
$plain = ProcessSeam::copies(['alfa_orders', '#__alfa_orders']);
sort($plain);
$want = [...$always, 'alfa_orders'];
sort($want);
$check('[PS4] ★ a copy of any table the derivation reads brings every table it writes', [\count($derivation['reads']) > 0, $lacking], [true, []]);
$check('[PS4] a table it does not read brings nothing more than every copy holds (the runner\'s tables, what Joomla\'s own plugins write and read on a record\'s save or delete, Joomla\'s extensions and what the alignment writes from them, Joomla\'s first-use registries) and the one named, once', $plain, $want);

// ── PS26 ────────────────────────────────────────────────────────────────────
echo "PS26 what Joomla's own plugins write on a record's save, change of state or delete\n";
// Every plugin of Joomla's own (ExtensionHelper's list of its extensions) in the site's plugins folder whose code acts
// on a record's save, change of state or delete, and why the seam lets it run in its copies.
$acting = [
    'actionlog/joomla' => 'writes the action log: held empty (EVENTS_EMPTY)',
    'system/fields' => 'writes the custom fields\' values, removes a deleted record\'s by its context\'s fields: the values held empty, the fields whole',
    'behaviour/taggable' => 'acts on a table that implements TaggableTableInterface alone: no table of the component does',
    'behaviour/versionable' => 'acts on a table that implements VersionableTableInterface alone: no table of the component does',
    'content/finder' => 'hands the event to Smart Search\'s adapters, those of Joomla\'s own components',
    'content/joomla' => 'acts on categories, workflows and the front end\'s article form; its change of state reads the content history and writes no row the component\'s records name',
    'system/schemaorg' => 'acts on the contexts it supports alone, Joomla\'s own components\'',
    'workflow/featuring' => 'acts on a component with workflows alone: the component has none',
    'workflow/publishing' => 'acts on a component with workflows alone: the component has none',
    'fields/sql' => 'a field type: reads its query, writes nothing',
    'media-action/resize' => 'resizes an uploaded image file: writes no table',
];
$events = '/\bon(?:Content(?:Before|After)(?:Save|Delete)|ContentChangeState|Table(?:Before|After)(?:Store|Delete))\b/';
$found = [];

foreach (glob(JPATH_ROOT . '/plugins/*/*', GLOB_ONLYDIR) ?: [] as $folder) {
    [$group, $element] = [basename(\dirname($folder)), basename($folder)];

    if (!\Joomla\CMS\Extension\ExtensionHelper::checkIfCoreExtension('plugin', $element, 0, $group)) {
        continue;
    }

    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() === 'php' && preg_match($events, (string) file_get_contents($file->getPathname())) === 1) {
            $found[] = $group . '/' . $element;

            break;
        }
    }
}

sort($found);
$listed = array_keys($acting);
sort($listed);
$source = is_dir($repository . '/administrator/src') ? $repository . '/administrator/src' : JPATH_ADMINISTRATOR . '/components/com_alfa/src';
$taggable = [];

foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php' && preg_match('/\b(?:TaggableTableInterface|VersionableTableInterface|WorkflowServiceInterface)\b/', (string) file_get_contents($file->getPathname())) === 1) {
        $taggable[] = substr($file->getPathname(), \strlen($source) + 1);
    }
}

$check('[PS26] ★ every plugin of Joomla\'s own that acts on a record\'s save, change of state or delete is one the seam accounts for (' . \count($found) . ' found): it writes what every first copy holds, or it never acts on the component\'s records, with why', [$found, $listed], [$listed, $found]);
$check('[PS26] ★ what they write is held with every first copy, empty, and what they read under a write\'s locks whole: the action log and the custom fields\' values, the custom fields (builds 92 and 94, PS6: the REST delete answered 409, then 500)', [
    array_values(array_intersect(['action_logs', 'fields_values', 'fields'], ProcessSeam::copies([]))), ProcessSeam::EVENTS_EMPTY, ProcessSeam::EVENTS_WHOLE,
], [['action_logs', 'fields_values', 'fields'], ['action_logs', 'fields_values'], ['fields']]);
$check('[PS26] no table or service of the component is taggable, versioned or under a workflow, so the tags, the versions and the workflows never act on its records', $taggable, []);

// ── PS27 ────────────────────────────────────────────────────────────────────
echo "PS27 what the product's own delete of a record writes beside its tables\n";
// Each delete's own step beyond the record's tables, read for the tables it names: the method the model's delete calls
// and the method of the service it reaches, with the methods of that class each calls in turn; a service that names its
// table by its TABLE is read by it. Every record a seam suite deletes was traced so (the hand-back of build 95); these
// two write beyond the families the kits hold.
$method = static function (string $file, string $name): string {
    $code = (string) file_get_contents($file);
    $at = strpos($code, 'function ' . $name . '(');

    return $at === false ? '' : substr($code, $at, (int) strpos($code, "\n    }\n", $at) - $at);
};
$reach = static function (string $file, string $name) use (&$reach, $method): array {
    $code = $method($file, $name);
    $tables = preg_match_all('/#__([a-z_]+)/', $code, $found) > 0 ? $found[1] : [];

    if (str_contains($code, 'self::TABLE') && preg_match("/const TABLE = '#__([a-z_]+)'/", (string) file_get_contents($file), $own) === 1) {
        $tables[] = $own[1];
    }

    foreach (preg_match_all('/\$this->([a-zA-Z]+)\(/', $code, $calls) > 0 ? array_unique($calls[1]) : [] as $call) {
        $tables = [...$tables, ...($call === $name ? [] : $reach($file, $call))];
    }

    $tables = array_values(array_unique($tables));
    sort($tables);

    return $tables;
};
$deletes = [
    'alfa_currencies' => [
        [$source . '/Model/CurrencyModel.php', 'repointCartsToDefaultCurrency', 'repointCurrency(', $source . '/Service/Cart/CartRepository.php', 'repointCurrency'],
    ],
    'alfa_items' => [
        [$source . '/Model/ItemModel.php', 'delete', 'removeLinesForItems(', $source . '/Service/Cart/CartRepository.php', 'removeLinesForItems'],
        [$source . '/Model/ItemModel.php', 'delete', 'StockAlerts::TABLE =>', $source . '/Service/StockAlert/StockAlerts.php', 'forgetCombinations'],
        // Its variants', which the product's save deletes.
        [$source . '/Helper/ItemFieldsAdminHelper.php', 'saveCombinations', 'removeLinesForCombinations(', $source . '/Service/Cart/CartRepository.php', 'removeLinesForCombinations'],
        [$source . '/Helper/ItemFieldsAdminHelper.php', 'saveCombinations', 'new StockAlerts($db))->forgetCombinations(', $source . '/Service/StockAlert/StockAlerts.php', 'forgetCombinations'],
    ],
];
$read = [];

foreach ($deletes as $table => $steps) {
    $calls = true;
    $tables = [];

    foreach ($steps as [$modelFile, $modelMethod, $call, $serviceFile, $serviceMethod]) {
        $calls = $calls && str_contains($method($modelFile, $modelMethod), $call);
        array_push($tables, ...$reach($serviceFile, $serviceMethod));
    }

    $tables = array_values(array_unique($tables));
    sort($tables);
    $read[$table] = [$calls, $tables];
}

$named = array_map(static function (array $written): array {
    $tables = array_keys($written);
    sort($tables);

    return [true, $tables];
}, ProcessSeam::DELETES);
$check('[PS27] ★ what a currency\'s and a product\'s delete write beyond their families (the carts\' repoint, the carts\' lines and the back-in-stock requests of a deleted product and of a deleted variant) is what DELETES names, read from the delete\'s code (build 95, PS6: the carts\' repoint refused in the REST delete)', $read, $named);
$unheld = [];

foreach (ProcessSeam::DELETES as $table => $written) {
    $unheld[$table] = array_values(array_diff(array_keys($written), ProcessSeam::copies([$table])));
}

$check('[PS27] ★ holding the record\'s table holds what its delete writes beside it', $unheld, array_map(static fn (): array => [], ProcessSeam::DELETES));

// ── PS10 ────────────────────────────────────────────────────────────────────
echo "PS10 the product's connections of its own\n";

if ($installed) {
    echo "  SKIP [PS10] the product's code is read in the repository: run the repository's copy with joomla=<docroot>\n";
} else {
    /** The product's PHP files under the package's own folders, each with its code alone (no comments), by its path in the repository. */
    $code = [];
    $folders = array_map(static fn (string $folder): string => $repository . '/' . $folder, ['administrator', 'site', 'api', 'plugins', 'modules']);

    foreach ($folders as $folder) {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr((string) $file, \strlen($repository) + 1);

            if ($file->getExtension() !== 'php' || preg_match('#(^|/)(tests|vendor)/#', $path) === 1) {
                continue;
            }

            $code[$path] = implode('', array_map(
                static fn ($token): string => \is_array($token) ? (\in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token,
                token_get_all((string) file_get_contents((string) $file)),
            ));
        }
    }

    $code['script.php'] = (string) file_get_contents($repository . '/script.php');
    $opening = array_keys(array_filter($code, static fn (string $text): bool => preg_match('/DatabaseFactory|->getDriver\(|\bnew\s+\\\\?(mysqli|PDO)\b|\bmysqli_(connect|init|real_connect)\(/', $text) === 1));
    $using = array_keys(array_filter($code, static fn (string $text): bool => str_contains($text, 'SchemaChange::')));
    sort($opening);
    sort($using);
    $writes = array_values(array_unique(array_map(
        static fn (string $table): string => (string) preg_replace('/^#__/', '', $table),
        [
            (string) (new \ReflectionClass(\Alfa\Component\Alfa\Administrator\Model\FormfieldModel::class))->getDefaultProperties()['orderUserInfoTableName'],
            \Alfa\Component\Alfa\Administrator\Service\Place\AddressPlaces::TABLE,
        ],
    )));
    $check('[PS10] ★ the product opens a connection of its own in SchemaChange alone, which FormfieldModel alone uses, for the customers\' details, the one table ProcessSeam::OWN_CONNECTIONS names', [
        $opening, $using, $writes,
    ], [
        ['administrator/src/Helper/SchemaChange.php'], ['administrator/src/Model/FormfieldModel.php'], array_keys(ProcessSeam::OWN_CONNECTIONS),
    ]);
}

$heldBefore = ProcessSeam::adoption();

try {
    ProcessSeam::engage(new \Joomla\Database\Sqlite\SqliteDriver(['database' => ':memory:']), 'alfa_user_info');
    $refusedOwn = 'held';
} catch (\LogicException $e) {
    $refusedOwn = $e->getMessage();
}

$check('[PS10] ★ engage() refuses to hold the customers\' details, naming what writes them on a connection of its own, and holds nothing', [$refusedOwn, ProcessSeam::adoption()], [
    'the seam cannot hold alfa_user_info: the product writes it on a connection of its own (' . ProcessSeam::OWN_CONNECTIONS['alfa_user_info'] . '), which no copy reaches',
    $heldBefore,
]);

// ── PS11 ────────────────────────────────────────────────────────────────────
echo "PS11 an operation under a monitor of the suite's own hands the seam's watch back\n";

/** A monitor that sees statements and does nothing with them: the seam's watch's stand-in, or a suite's own. */
$quiet = static fn (): QueryMonitorInterface => new class () implements QueryMonitorInterface {
    /**
     * @param string     $sql         The statement.
     * @param array|null $boundParams Its bound values.
     */
    public function startQuery(string $sql, ?array $boundParams = null): void
    {
    }

    /**
     * The statement ran.
     */
    public function stopQuery(): void
    {
    }
};

/** monitored() without its finally: the mutation the arm proves is caught. */
$withoutFinally = static function (DatabaseDriver $db, QueryMonitorInterface $monitor, callable $work): mixed {
    $found = $db->getMonitor();
    $db->setMonitor($monitor);
    $done = $work();
    $db->setMonitor($found);

    return $done;
};
$standIn = new \Joomla\Database\Sqlite\SqliteDriver(['driver' => 'sqlite', 'database' => ':memory:']);
$watch = $quiet();
/** The suite's own monitor: the statements it saw. */
$theirs = new class () implements QueryMonitorInterface {
    /** @var list<string> */
    public array $seen = [];

    /**
     * @param string     $sql         The statement.
     * @param array|null $boundParams Its bound values.
     */
    public function startQuery(string $sql, ?array $boundParams = null): void
    {
        $this->seen[] = $sql;
    }

    /**
     * The statement ran.
     */
    public function stopQuery(): void
    {
    }
};
$fails = static function () use ($standIn): never {
    $standIn->setQuery('SELECT 7')->execute();

    throw new \RuntimeException('the operation failed');
};
$after = static function (callable $call) use ($standIn, $watch): array {
    $standIn->setMonitor($watch);

    try {
        $call();
        $said = 'returned';
    } catch (\RuntimeException $e) {
        $said = $e->getMessage();
    }

    return [$said, $standIn->getMonitor() === $watch];
};
$kept = $after(static fn (): mixed => ProcessSeam::monitored($standIn, $theirs, $fails));
$ranUnder = $theirs->seen === ['SELECT 7'];
$check('[PS11] ★ an operation that throws under the suite\'s monitor: it ran under that monitor, what it threw is thrown on, and the watch is back; the same call without its finally loses the watch; no monitor runs the operation as it is', [
    $kept, $ranUnder, $after(static fn (): mixed => $withoutFinally($standIn, $theirs, $fails)), $after(static fn (): int => ProcessSeam::monitored($standIn, null, static fn (): int => 7)),
], [['the operation failed', true], true, ['the operation failed', false], ['returned', true]]);

// ── PS22 ────────────────────────────────────────────────────────────────────
echo "PS22 what the seal lets a process write: what it owns\n";
$letsOut = [];
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' child=lets' . ($installed ? '' : ' ' . escapeshellarg('joomla=' . ($options['joomla'] ?? ''))) . ' 2>&1', $letsOut, $letsCode);
$check('[PS22] ★ the session\'s copy on the connection that made it and not on another, every table of the run it is on on any connection, not another table of the shop\'s (build 88: a run\'s users, session and drop, and the shop\'s session row at the end, were refused)', [
    $letsCode, json_decode((string) end($letsOut), true),
], [0, [
    'site' => ['ps22_session' => true, 'ps22_users' => false, 'ps22_alfa_items' => false],
    'elsewhere' => ['ps22_session' => false],
    'run' => ['zpsrun000000_users' => true, 'zpsrun000000_session' => true, 'zpsrun000000_alfa_items' => true, 'ps22_alfa_items' => false],
]]);

// ── PS13 ────────────────────────────────────────────────────────────────────
echo "PS13 the seal reads off a statement every table it writes or locks, those a write reads included\n";
$reached = [
    'an INSERT ... SELECT: the table it writes and the one it reads' => "INSERT INTO `jos_alfa_items` (a) SELECT a FROM `jos_alfa_categories`",
    'a subquery in an INSERT\'s values' => "INSERT INTO jos_alfa_meta (name, value) VALUES ('a', (SELECT MAX(id) FROM jos_alfa_items))",
    'a REPLACE, a name inside its strings none' => "REPLACE INTO jos_alfa_meta (name, value) VALUES ('a', 'jos_b'), ('it''s jos_users', \"jos_x\"), ('a \\' jos_y', 'b')",
    'an UPDATE, its joins and its subqueries' => "UPDATE `jos_alfa_items` AS i INNER JOIN `jos_alfa_categories` AS c ON c.id = i.id_category_default SET i.state = 0 WHERE c.id IN (SELECT id FROM `jos_alfa_tasks`)",
    'an UPDATE with a subquery after its SET' => "UPDATE `jos_alfa_items` SET stock = (SELECT SUM(quantity) FROM `jos_alfa_inventory_stock` WHERE item_id = 1)",
    'a DELETE, its joins' => "DELETE c FROM `jos_alfa_cart` AS c LEFT JOIN `jos_users` AS u ON u.id = c.id_customer WHERE u.id IS NULL",
    'a DELETE with a subquery' => "DELETE FROM `jos_alfa_tasks` WHERE id IN (SELECT id FROM `jos_alfa_meta`)",
    'a locking read' => "SELECT id FROM `jos_alfa_tasks` WHERE id = 1 FOR UPDATE",
    'a shared lock' => "SELECT id FROM jos_alfa_tasks LOCK IN SHARE MODE",
    'a plain read' => "SELECT id FROM `jos_alfa_tasks` WHERE id = 1",
    'a temporary table made' => "CREATE TEMPORARY TABLE `jos_scratch` LIKE `jos_alfa_items`",
    'a temporary table made from a SELECT' => "CREATE TEMPORARY TABLE `jos_scratch` SELECT id FROM `jos_alfa_items` WHERE state = 1",
    'a temporary table dropped' => "DROP TEMPORARY TABLE IF EXISTS `jos_scratch`",
    'a column added' => "ALTER TABLE `jos_alfa_items` ADD COLUMN x INT",
    'a table emptied' => "TRUNCATE TABLE `jos_alfa_tasks`",
    'a table locked' => "LOCK TABLES `jos_alfa_items` WRITE",
];
$check('[PS13] ★ what each statement reaches, by name with the prefix', array_map(static fn (string $sql): array => ProcessSeam::reaches(sql: $sql, prefix: 'jos_'), $reached), [
    'an INSERT ... SELECT: the table it writes and the one it reads' => ['jos_alfa_items', 'jos_alfa_categories'],
    'a subquery in an INSERT\'s values' => ['jos_alfa_meta', 'jos_alfa_items'],
    'a REPLACE, a name inside its strings none' => ['jos_alfa_meta'],
    'an UPDATE, its joins and its subqueries' => ['jos_alfa_items', 'jos_alfa_categories', 'jos_alfa_tasks'],
    'an UPDATE with a subquery after its SET' => ['jos_alfa_items', 'jos_alfa_inventory_stock'],
    'a DELETE, its joins' => ['jos_alfa_cart', 'jos_users'],
    'a DELETE with a subquery' => ['jos_alfa_tasks', 'jos_alfa_meta'],
    'a locking read' => ['jos_alfa_tasks'],
    'a shared lock' => ['jos_alfa_tasks'],
    'a plain read' => [],
    'a temporary table made' => [],
    'a temporary table made from a SELECT' => ['jos_alfa_items'],
    'a temporary table dropped' => [],
    'a column added' => ['jos_alfa_items'],
    'a table emptied' => ['jos_alfa_tasks'],
    'a table locked' => ['jos_alfa_items'],
]);

try {
    ProcessSeam::seal();
    $sealedFirst = 'sealed';
} catch (\LogicException $e) {
    $sealedFirst = $e->getMessage();
}

$check('[PS13] a process that holds no copy cannot be sealed', $sealedFirst, 'the seam seals a process that holds copies: engage() first');

if (!$installed) {
    echo "  SKIP [PS1] a REST request's process and the suite's copies need a site: run the installed copy\n";
    echo "  SKIP [PS2] a notice a process of the suite raises needs a site: run the installed copy\n";
    echo "  SKIP [PS5] the alignment over a copy needs a site: run the installed copy\n";
    echo "  SKIP [PS6] a table read back needs a site: run the installed copy\n";
    echo "  SKIP [PS7] the shop's foreign keys in the copies need a site: run the installed copy\n";
    echo "  SKIP [PS8] a change of a real row needs a site: run the installed copy\n";
    echo "  SKIP [PS9] a run's processes and the shop's tables need a site: run the installed copy\n";
    echo "  SKIP [PS11] the seam's own watch needs a site: run the installed copy\n";
    echo "  SKIP [PS14] a sealed process and the shop's tables need a site: run the installed copy\n";
    echo "  SKIP [PS15] a sealed process's session needs a site: run the installed copy\n";
    echo "  SKIP [PS16] a sealed process's cache needs a site: run the installed copy\n";
    echo "  SKIP [PS17] a sealed process and Joomla's first-use registry need a site: run the installed copy\n";
    echo "  SKIP [PS18] a sealed process and the shop's receivers need a site: run the installed copy\n";
    echo "  SKIP [PS19] the shop's extensions and their copy need a site: run the installed copy\n";
    echo "  SKIP [PS20] a process's log lines beside the copies need a site: run the installed copy\n";
    echo "  SKIP [PS21] the copies' folders and a sealed image's save need a site: run the installed copy\n";
    echo "  SKIP [PS23] a sealed process's hold of a table that numbers its rows needs a site: run the installed copy\n";
    echo "  SKIP [PS24] the copies' folders on the site's tmp need a site: run the installed copy\n";
    echo "  SKIP [PS25] a sealed process's session needs a site: run the installed copy\n";
} else {
    $p = $db->getPrefix();
    $census = BackgroundTables::second();
    $run = 'PS' . strtoupper(bin2hex(random_bytes(3)));
    $key = 'ps-' . strtolower($run);
    $inShop = static fn (): int => (int) $census->setQuery(
        "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key LIKE " . $census->quote($key . '-%'),
    )->loadResult();
    $api = null;

    try {
        ProcessSeam::engage($db);
        // The run's own Super User and its token, in the seam's copies (OwnShop, which makes them only under the seal),
        // which each request's process adopts; the arms below write as each says (build 88: PS0, refused unsealed).
        ProcessSeam::seal();

        try {
            $api = ApiCall::open($db, (string) $app->get('secret'));
        } finally {
            ProcessSeam::unseal();
        }

        // [PS1]
        echo "PS1 a REST request holds the suite's copies, and the suite reads what it wrote\n";
        $notice = ProcessSeam::insert('alfa_notifications', [
            'dedup_key' => $key . '-rest', 'notify_group' => '', 'severity' => 'info', 'title' => $run . ' notice',
            'message' => $run . ' message', 'url' => 'index.php?option=com_alfa&view=dashboard', 'dismissible' => 1,
            'created' => gmdate('Y-m-d H:i:s'),
        ]);
        $listed = static function (array $answer) use ($notice): array {
            foreach ((array) ($answer['json']['data'] ?? []) as $row) {
                if ((int) ($row['id'] ?? 0) === $notice) {
                    return [(string) ($row['attributes']['title'] ?? ''), ($row['attributes']['read'] ?? null) !== null];
                }
            }

            return [];
        };
        $bell = $api->request('GET', 'v1/alfa/notifications?filter[search]=' . rawurlencode($run . ' notice'));
        $read = $api->request('POST', 'v1/alfa/notifications/' . $notice . '/read');
        $reported = $read['runner']['alfa_notifications'][(string) $notice] ?? null;
        $held = ProcessSeam::carry($read['runner'], 'alfa_notifications', [$notice]);
        $readHere = (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE id = {$notice} AND readed IS NOT NULL")->loadResult();
        $bellAgain = $api->request('GET', 'v1/alfa/notifications?filter[search]=' . rawurlencode($run . ' notice'));
        $check('[PS1] ★ the bell lists the notice the suite made in its copy; Mark read answers it and its write; held, the suite reads it read, and the next request lists it read; no PHP warning in any', [
            $bell['status'], $listed($bell), $read['status'], \is_array($reported) && ($reported['readed'] ?? null) !== null, $held, $readHere,
            $bellAgain['status'], $listed($bellAgain), [...$bell['log'], ...$read['log'], ...$bellAgain['log']],
        ], [200, [$run . ' notice', false], 200, true, 1, 1, 200, [$run . ' notice', true], []]);
        $check('[PS1] the shop\'s bells hold nothing of the run\'s', $inShop(), 0);

        // [PS2]
        echo "PS2 a notice a process of the suite raises is counted by the suite\n";
        $process = proc_open(
            [PHP_BINARY, __FILE__, 'child=notice', 'key=' . $key . '-child', 'title=' . $run . ' raised by a process of the suite'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            getcwd(),
        );
        $said = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $answer = json_decode(trim((string) strtok($said, "\n")), true) ?: [];
        $raised = array_values(array_filter(
            (array) ($answer['runner']['alfa_notifications'] ?? []),
            static fn ($row): bool => \is_array($row) && ($row['dedup_key'] ?? '') === $key . '-child',
        ));

        if ($raised === []) {
            echo '    the process said: ' . substr(trim($said . ' ' . $errors), 0, 400) . "\n";
        }

        $adoptedThere = '';

        try {
            ProcessSeam::adopted(stated: $answer['seam'] ?? null, process: 'the [PS2] process');
        } catch (\RuntimeException $e) {
            $adoptedThere = $e->getMessage();
        }

        $heldChild = ProcessSeam::carry((array) ($answer['runner'] ?? []), 'alfa_notifications');
        $counted = (int) $db->setQuery(
            "SELECT COUNT(*) FROM `{$p}alfa_notifications` WHERE dedup_key = " . $db->quote($key . '-child'),
        )->loadResult();
        $check('[PS2] ★ the process held the run\'s copies and stated it, raised its notice in its copy and said so; the suite holds it and counts it once', [$code, $adoptedThere, \count($raised), $heldChild >= 1, $counted], [0, '', 1, true, 1]);
        $check('[PS2] the shop\'s bells hold nothing of the run\'s', $inShop(), 0);
        $check('[PS2] no shop row changed: the run\'s rows were its processes\' copies alone', ProcessSeam::untouched(), []);

        // [PS6]
        echo "PS6 a table held beside the runner's is read back once the suite names it\n";
        $currencies = 'alfa_currencies';
        ProcessSeam::engage($db, $currencies);
        $taken = array_map('strval', $db->setQuery("SELECT code FROM `{$p}{$currencies}`")->loadColumn() ?: []);

        do {
            $code = 'Q' . chr(random_int(65, 90)) . chr(random_int(65, 90));
        } while (\in_array($code, $taken, true));

        $currency = ProcessSeam::insert($currencies, [
            'name' => $run . ' currency', 'code' => $code, 'symbol' => 'Q', 'decimal_place' => 2, 'decimal_separator' => ',',
            'thousand_separator' => '.', 'format_pattern' => '{number}{symbol}', 'ordering' => 0, 'state' => 0,
        ]);
        $stateHere = static fn (): ?int => ($state = $db->setQuery("SELECT state FROM `{$p}{$currencies}` WHERE id = {$currency}")->loadResult()) === null ? null : (int) $state;
        $stateThere = static fn (array $answer): mixed => $answer['json']['data']['attributes']['state'] ?? 'absent';
        $unnamed = $api->request('POST', 'v1/alfa/currencies/state', ['cid' => [$currency], 'state' => 1]);

        try {
            ProcessSeam::carry($unnamed['runner'], $currencies);
            $carriedUnnamed = 'carried';
        } catch (\LogicException) {
            $carriedUnnamed = 'refused';
        }

        $check('[PS6] ★ before the suite names the table, what a request writes there is not in its answer, carry() refuses it, and the suite reads its copy as it was', [
            $unnamed['status'], \array_key_exists($currencies, $unnamed['runner']), $carriedUnnamed, $stateHere(),
        ], [200, false, 'refused', 0]);

        ProcessSeam::readBack($currencies);
        $published = $api->request('POST', 'v1/alfa/currencies/state', ['cid' => [$currency], 'state' => 1]);
        $reported = $published['runner'][$currencies][(string) $currency] ?? null;
        $held = ProcessSeam::carry($published['runner'], $currencies);
        $readAgain = $api->request('GET', 'v1/alfa/currencies/' . $currency);
        $check('[PS6] ★ named, a currency of the run\'s copy published over REST is in the answer; held, the suite reads it published, and so does the next request', [
            $published['status'], (int) ($reported['state'] ?? -1), $held, $stateHere(), $readAgain['status'], $stateThere($readAgain),
        ], [200, 1, 1, 1, 200, 1]);

        // A currency is deleted from the trash only, over REST as in the administrator (the product's rule since
        // 2.2.1: a delete of one not in the trash answers 409, nothing deleted, as build 93 got): to the trash first,
        // held, then deleted.
        $trashed = $api->request('POST', 'v1/alfa/currencies/state', ['cid' => [$currency], 'state' => -2]);
        ProcessSeam::carry($trashed['runner'], $currencies);
        $deleted = $api->request('DELETE', 'v1/alfa/currencies/' . $currency);
        $goneRows = (array) ($deleted['runner'][$currencies] ?? []);
        $reportedGone = \array_key_exists((string) $currency, $goneRows) && $goneRows[(string) $currency] === null;
        ProcessSeam::carry($deleted['runner'], $currencies);
        // What a request told its user beside a message (a warning, an error), and what the default seal refused in it.
        $told = static fn (array $answer): array => array_values(array_filter($answer['messages'], static fn (string $line): bool => !str_starts_with($line, 'message: ')));
        $check('[PS6] ★ moved to the trash and deleted over REST, it is said gone in the answer, gone from the suite\'s copy, and the next request does not find it; neither request told a warning or had a statement refused (build 95: the delete\'s repoint of the carts refused, a warning, and 204 all the same)', [
            $trashed['status'], $deleted['status'], $reportedGone, $stateHere(), $api->request('GET', 'v1/alfa/currencies/' . $currency)['status'],
            [...$unnamed['log'], ...$published['log'], ...$readAgain['log'], ...$trashed['log'], ...$deleted['log']],
            [...$told($trashed), ...$told($deleted)], [...$trashed['refused'], ...$deleted['refused']],
        ], [200, 204, true, null, 404, [], [], []]);
        $check('[PS6] the shop\'s currencies hold nothing of the run\'s, and no shop row changed', [
            (int) $census->setQuery("SELECT COUNT(*) FROM `{$p}{$currencies}` WHERE id = {$currency} OR code = " . $census->quote($code))->loadResult(),
            ProcessSeam::untouched(),
        ], [0, []]);
    } catch (\Throwable $e) {
        $check('[PS0] the run reached its arms', $e::class . ': ' . $e->getMessage(), 'no Throwable');
    }

    // [PS5] The memberships of the copy of the group map, the run's own Super User's among them (OwnShop made it there).
    echo "PS5 a membership taken away in a copy leaves the shop's group sets and price contexts\n";
    $shopSets = static fn (): array => [
        array_map('intval', $census->setQuery("SELECT id FROM `{$p}alfa_price_group_sets` ORDER BY id")->loadColumn() ?: []),
        array_map('intval', $census->setQuery("SELECT id FROM `{$p}alfa_price_contexts` ORDER BY id")->loadColumn() ?: []),
    ];

    try {
        $before = $shopSets();
        // The alignment would drop the shop's own: none of those it held may be gone. One more is the shop's, which
        // prepares them on its own meanwhile (BackgroundTables), and is printed.
        $gone = static function () use ($shopSets, $before): array {
            $now = $shopSets();
            $added = array_map(array_diff(...), $now, $before);
            BackgroundTables::say(judged: [], arm: 'PS5', others: array_map(
                static fn (string $what, int $id): string => $what . ' ' . $id . ' made while the arm ran: the shop prepares it on its own, not counted',
                [...array_fill(0, \count($added[0]), 'group set'), ...array_fill(0, \count($added[1]), 'price context')],
                [...$added[0], ...$added[1]],
            ));

            return array_map(array_values(...), array_map(array_diff(...), $before, $now));
        };
        ProcessSeam::engage($db, 'user_usergroup_map');
        $unheld = array_values(array_filter($derivation['writes'], static fn (string $table): bool => !ProcessSeam::holds($table)));

        // Never run over a copy that does not hold what the alignment writes: it would drop the shop's own rows.
        if ($unheld !== []) {
            $check('[PS5] ★ the alignment runs over the copy only with every table it writes held', $unheld, []);
        } else {
            $copySets = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_price_group_sets`")->loadResult();
            $groups = array_map('intval', $db->setQuery("SELECT DISTINCT group_id FROM `{$p}user_usergroup_map`")->loadColumn() ?: []);
            $setsBefore = $copySets();
            $taken = $groups === [] ? 0 : ProcessSeam::delete('user_usergroup_map', ['group_id' => $groups]);
            (new PriceIndexSyncService())->alignContexts();
            echo "  note [PS5] memberships taken away in the copy: {$taken}; group sets in the copy {$setsBefore} before the alignment and "
                . $copySets() . ' after; in the shop ' . \count($before[0]) . "\n";
            $check('[PS5] ★ every membership taken away in the copy, then the alignment every save runs: none of the shop\'s group sets and price contexts is gone, read on the census connection', [$taken > 0, $gone()], [true, [[], []]]);
            $check('[PS5] no shop row changed (ProcessSeam::untouched())', ProcessSeam::untouched(), []);
        }
    } catch (\Throwable $e) {
        $check('[PS5] the arm reached its end', $e::class . ': ' . $e->getMessage(), 'no Throwable');
    }

    // [PS7] The run's own rows in the copies of the index and its rules: a context of the run's, a product's rows in two
    // periods, each with a rule beside it.
    echo "PS7 the shop's foreign keys hold in the copies\n";

    try {
        ProcessSeam::engage($db, 'alfa_taxes');
        $epoch = '1000-01-01 00:00:00';
        $later = '2000-01-01 00:00:00';
        $item = (int) $db->setQuery("SELECT COALESCE(MIN(id), 0) FROM `{$p}alfa_items`")->loadResult();
        $set = ProcessSeam::insert('alfa_price_group_sets', ['group_list' => $key, 'digest' => sha1($key)]);
        $context = ProcessSeam::insert('alfa_price_contexts', [
            'currency_id' => 0, 'rule_place_id' => 0, 'price_place_id' => 0, 'priced_at_place_id' => 0, 'group_set_id' => $set, 'user_id' => 0, 'generation' => 1, 'is_live' => null,
        ]);
        $row = static fn (string $from): array => ['context_id' => $context, 'item_id' => $item, 'combination_id' => 0, 'valid_from' => $from];
        $write = static function (string $from) use ($row): void {
            ProcessSeam::link('alfa_items_price_index', $row($from));
            ProcessSeam::link('alfa_items_price_index_discounts', $row($from) + ['discount_id' => 1]);
        };
        $rules = static fn (): array => $db->setQuery("SELECT valid_from FROM `{$p}alfa_items_price_index_discounts` WHERE context_id = {$context} ORDER BY valid_from")->loadColumn() ?: [];
        $rows = static fn (): int => (int) $db->setQuery("SELECT COUNT(*) FROM `{$p}alfa_items_price_index` WHERE context_id = {$context}")->loadResult();
        $write($epoch);
        $write($later);

        // A row removed takes its rule; written again with it, nothing breaks on the rule's key.
        ProcessSeam::delete('alfa_items_price_index', ['context_id' => $context, 'valid_from' => $epoch]);
        $afterRow = $rules();
        $write($epoch);
        $again = $rules();

        // A monitor of the suite's own stands in the seam's place for the context's removal, then hands it back.
        ProcessSeam::monitored($db, $quiet(), static fn (): int => ProcessSeam::delete('alfa_price_contexts', ['id' => $context]));

        $check('[PS7] ★ an index row removed takes its rule and leaves the other period\'s; written again with its rule, nothing breaks; the context removed unwatched takes its rows and their rules once the watch is back',
            [$afterRow, $again, $rows(), $rules()], [[$later], [$epoch, $later], 0, []]);
        $check('[PS7] no shop row changed, and the seam\'s watch was handed back (ProcessSeam::untouched())', ProcessSeam::untouched(), []);
    } catch (\Throwable $e) {
        $check('[PS7] the arm reached its end', $e::class . ': ' . $e->getMessage(), 'no Throwable');
    }

    // [PS8] In a process on a run of its own tables: nothing of it is written in the shop's tables.
    echo "PS8 a change of a real row is counted only when it is the run's\n";
    $process = proc_open([PHP_BINARY, __FILE__, 'child=claims'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    // Its answer is its line of JSON, whatever the harness printed around it (build 93: OwnShop's "fixture ids:" lines
    // came before and after it, and the last line was read).
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => str_starts_with($line, '{')));
    $claimsSaid = json_decode((string) ($lines[0] ?? ''), true) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
    $claims = (array) ($claimsSaid['claims'] ?? []);
    $row = static fn (string $whose): string => 'alfa_action_once ' . ($claims[$whose][0] ?? '?') . '/' . ($claims[$whose][1] ?? '?') . ': claimed changed in the shop';
    $about = static fn (array $lines, string $whose): array => array_values(array_filter(array_map('strval', $lines), static fn (string $line): bool => str_starts_with($line, $row($whose))));
    $counted = (array) ($claimsSaid['counted'] ?? []);
    $shownLines = (array) ($claimsSaid['shown'] ?? []);
    $check('[PS8] ★ on a run: the change that names the run\'s user is counted, naming the table, the row, the column and why; the change that names no one of the run is not counted and is shown as an ENV line naming them', [
        $claimsSaid['run'] ?? $claimsSaid, \count($about($counted, 'ours')), str_contains((string) ($about($counted, 'ours')[0] ?? ''), 'by the run (id_user names users ' . ($claims['ours'][0] ?? '?')),
        $about($counted, 'theirs'), \count($about($shownLines, 'theirs')), str_contains((string) ($about($shownLines, 'theirs')[0] ?? ''), 'not by the run'),
    ], [true, 1, true, [], 1, true]);

    // [PS9] A run of this suite's own, in a process of its own: what it counts never reaches this run's verdict.
    echo "PS9 a process of the run that did not hold the copies fails the run\n";
    $process = proc_open([PHP_BINARY, __FILE__, 'child=stray'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => $line !== ''));
    $answer = ps_answer($lines) ?: [];

    if ($answer === []) {
        echo '    the run said: ' . substr(trim($said . ' ' . $errors), 0, 400) . "\n";
    }

    echo (string) ($answer['shown'] ?? '');
    $heldThere = '';

    try {
        ProcessSeam::adopted(stated: $answer['seam'] ?? null, process: 'the [PS9] run');
    } catch (\RuntimeException $e) {
        $heldThere = $e->getMessage();
    }

    $counted = array_map('strval', (array) ($answer['counted'] ?? []));
    $check('[PS9] ★ the worker that stated nothing of the copies does not start and the plain process naming a table the run holds is refused, each named with what it lacked; untouched() counts both, the run fails; the run itself held the copies', [
        $heldThere,
        preg_match('/^ProcessSeam: the worker alfa-seam-stray-\S+ did not hold the run\'s copies: it stated nothing of them; /', (string) ($answer['worker'] ?? '')),
        (string) ($answer['plain'] ?? ''),
        \count(array_filter($counted, static fn (string $line): bool => str_starts_with($line, 'a process of the run: '))),
        $code,
    ], [
        '', 1, 'ProcessSeam: the plain process holds no copy and names alfa_tasks, which the run holds; what it writes there reaches the shop\'s real rows', 2, 1,
    ]);

    // [PS11] on the seam's own driver: what untouched() says after each, the watch put back by hand after the mutation.
    $seamWatch = $db->getMonitor();
    $unwatched = static fn (): int => \count(array_filter(ProcessSeam::untouched(), static fn (string $line): bool => str_contains($line, 'no longer watched')));
    $after(static fn (): mixed => $withoutFinally($db, $quiet(), $fails));
    $lost = [$db->getMonitor() === $seamWatch, $unwatched()];
    $db->setMonitor($seamWatch);
    $after(static fn (): mixed => ProcessSeam::monitored($db, $quiet(), $fails));
    $check('[PS11] ★ on the seam\'s own driver: the call without its finally leaves the watch lost and untouched() counts it; monitored() leaves it in place and untouched() counts nothing of it', [
        $lost, [$db->getMonitor() === $seamWatch, $unwatched()],
    ], [[false, 1], [true, 0]]);

    // [PS14] In a process of its own, so what its untouched() counts never reaches this run's.
    echo "PS14 a sealed process writes only what it holds\n";
    $process = proc_open([PHP_BINARY, __FILE__, 'child=sealed'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => $line !== ''));
    $answer = ps_answer($lines) ?: [];

    if ($answer === []) {
        echo '    the process said: ' . substr(trim($said . ' ' . $errors), 0, 400) . "\n";
    }

    $counted = array_map('strval', (array) ($answer['counted'] ?? []));
    $real = (array) ($answer['real'] ?? []);
    $check('[PS14] ★ sealed: a write to a table it holds and to a temporary table of its own runs; a table made among the shop\'s, a write to a table it does not hold, a locking read of one, a write to a table it holds that reads one and the same write under a monitor of its own are refused before they run, the shop\'s tables holding what they held and no table made there; untouched() counts each refusal, naming the table', [
        $answer['held'] ?? null, $answer['temporary'] ?? null, $answer['made'] ?? null,
        $answer['outside'] ?? null, $answer['locked'] ?? null, $answer['read under a write'] ?? null, $answer['monitored'] ?? null,
        \count($real) === 2 && $real[0] === $real[1], $answer['left'] ?? null,
        \count(array_filter($counted, static fn (string $line): bool => str_starts_with($line, 'a statement the seal refused, before it ran: it reaches ' . $p . 'alfa_action_once, '))),
        \count($counted),
    ], ['ran', 'ran, ran', 'refused', 'refused', 'refused', 'refused', 'refused', true, 0, 4, 5]);

    // [PS15] In a process of its own, whose session nothing started before it sealed itself.
    echo "PS15 sealed work that asks for the session first runs\n";
    $process = proc_open([PHP_BINARY, __FILE__, 'child=session'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => $line !== ''));
    $answer = ps_answer($lines) ?: [];

    if ($answer === []) {
        echo '    the process said: ' . substr(trim($said . ' ' . $errors), 0, 400) . "\n";
    }

    $check('[PS15] ★ a process whose session nothing started (not by holding the copies either) seals itself; its sealed work asks for the session (a user state) and runs, and untouched() counts nothing; the shop\'s #__session holds no row of its session (its row is in the process\'s own copy, DefaultSeal)', [
        $answer['before'] ?? null, $answer['engaged'] ?? null, $answer['work'] ?? null, $answer['counted'] ?? null,
        ($answer['id'] ?? '') !== '' ? (int) $census->setQuery('SELECT COUNT(*) FROM ' . $census->quoteName($p . 'session') . ' WHERE session_id = ' . $census->quote((string) $answer['id']))->loadResult() : 'no session',
    ], [false, false, 'sealed', [], 0]);

    // [PS23] In a process of its own, so what its untouched() counts never reaches this run's.
    echo "PS23 a table that numbers its rows, held while sealed\n";
    $process = proc_open([PHP_BINARY, __FILE__, 'child=serial'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => $line !== ''));
    $serial = ps_answer($lines) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
    $check('[PS23] ★ sealed, Joomla\'s users held: the hold runs, the copy counts as held when the seam sets its counter, and untouched() counts nothing', [
        $serial['engaged'] ?? $serial, $serial['held when numbered'] ?? null, $serial['counted'] ?? null,
    ], ['ran', [true], []]);

    // [PS24] In processes of their own, so their folders' end is seen.
    echo "PS24 the copies' folders are the process's that made the copies\n";
    $answer = static function (array $command) use (&$code): array {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
        $said = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => $line !== ''));

        return json_decode((string) ($lines[0] ?? ''), true) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
    };
    $code = 0;
    $killed = $answer([PHP_BINARY, __FILE__, 'child=folders']);
    $check('[PS24] ★ a process that adopts the copies, killed mid-work (SIGKILL), held them and leaves no folder: it made none; the folders of the process that made the copies are gone once it ended', [
        $killed['adopter']['ready'] ?? $killed, $killed['adopter']['seam'] ?? null, $killed['made by the adopter'] ?? null,
        ($killed['own'] ?? '') !== '' && !is_dir(JPATH_ROOT . '/tmp/' . $killed['own']),
    ], [true, true, [], true]);
    $refused = $answer([PHP_BINARY, __FILE__, 'child=refused']);
    $check('[PS24] ★ a process that ends on its seal\'s refusal (exit 255) leaves none of its folders', [
        $code, $refused['made'] ?? $refused, ($refused['own'] ?? '') !== '' && !is_dir(JPATH_ROOT . '/tmp/' . $refused['own']),
        !is_dir(JPATH_ROOT . '/tmp/' . str_replace('_media', '_downloads', (string) ($refused['own'] ?? ''))),
    ], [255, true, true, true]);

    // [PS25] In a process of its own, whose session nothing started before the operation.
    echo "PS25 a session started inside an operation the suite watches\n";
    $process = proc_open([PHP_BINARY, __FILE__, 'child=monitoredsession'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => str_starts_with($line, '{')));
    $watched = json_decode((string) ($lines[0] ?? ''), true) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
    $check('[PS25] ★ sealed, the session started inside an operation under the suite\'s monitor: the operation runs, the shop\'s #__session holds no row of the session, and nothing is counted', [
        $watched['work'] ?? $watched, $watched['counted'] ?? null,
        ($watched['id'] ?? '') !== '' ? (int) $census->setQuery('SELECT COUNT(*) FROM ' . $census->quoteName($p . 'session') . ' WHERE session_id = ' . $census->quote((string) $watched['id']))->loadResult() : 'no session',
    ], ['monitored', [], 0]);

    // [PS16] In a process of its own, so the folder it keeps its cache in is removed when it ends.
    echo "PS16 a sealed process keeps its cache in a folder of its own\n";
    $group = 'com_alfa.ps16-' . bin2hex(random_bytes(4));
    $process = proc_open([PHP_BINARY, __FILE__, 'child=cache', 'group=' . $group], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => $line !== ''));
    $answer = ps_answer($lines) ?: [];

    if ($answer === []) {
        echo '    the process said: ' . substr(trim($said . ' ' . $errors), 0, 400) . "\n";
    }

    // The site's cache folders: the site's and the administrator's, and the one its configuration names.
    $siteFolders = array_values(array_unique(array_filter([JPATH_SITE . '/cache', JPATH_ADMINISTRATOR . '/cache', (string) ($answer['site'] ?? '')])));
    $reached = array_values(array_filter($siteFolders, static fn (string $folder): bool => file_exists($folder . '/' . $group)));
    $check('[PS16] ★ sealed, a cache group filled as the product\'s caches fill one is kept in the process\'s own folder, in files, and read back from there; the categories\' cache made before the seam is made again there; the group reaches none of the site\'s cache folders, the process\'s folder is gone once it ended, and untouched() counts nothing', [
        $answer['categories'] ?? null, $answer['kept'] ?? null, $answer['answers'] ?? null, $answer['ran'] ?? null,
        $reached, isset($answer['folder']) && $answer['folder'] !== '' && !file_exists((string) $answer['folder']), $answer['counted'] ?? null,
    ], [[true, true], [true, true, 'file', true], ['ps16', 'ps16'], 1, [], true, []]);

    // [PS17] In processes of their own, so what their untouched() counts never reaches this run's.
    echo "PS17 Joomla's first-use registry is held with the runner's tables\n";
    $firstUse = [];

    foreach (['1', '0'] as $hold) {
        $process = proc_open([PHP_BINARY, __FILE__, 'child=firstuse', 'hold=' . $hold], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
        $said = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => $line !== ''));
        $firstUse[$hold] = ps_answer($lines) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
    }

    $naming = static fn (array $answer): int => \count(array_filter(
        array_map('strval', (array) ($answer['counted'] ?? [])),
        static fn (string $line): bool => str_starts_with($line, 'a statement the seal refused, before it ran: it reaches ' . $p . 'finder_types,'),
    ));
    $check('[PS17] ★ held: the content event a save fires and a type of the run\'s own register in the copy, nothing refused, the shop\'s registry as it was, nothing counted', [
        $firstUse['1']['event'] ?? $firstUse['1'], $firstUse['1']['own'] ?? null, $firstUse['1']['copy'] ?? null, $firstUse['1']['shop'] ?? null, $firstUse['1']['counted'] ?? null,
    ], ['ran', 'ran', 1, true, []]);
    $check('[PS17] ★ taken out of the copies, as the seam was: the run\'s own type is refused before it runs, the shop\'s registry as it was, and untouched() counts it, naming the table', [
        $firstUse['0']['own'] ?? $firstUse['0'], $firstUse['0']['shop'] ?? null, $naming($firstUse['0']) >= 1,
    ], ['refused', true, true]);

    // [PS18] In processes of their own, each on a run of its own tables, so what their untouched() counts never reaches
    // this run's.
    echo "PS18 the receivers are held empty\n";
    $sent = [];

    foreach (['1', '0'] as $hold) {
        $process = proc_open([PHP_BINARY, __FILE__, 'child=receivers', 'hold=' . $hold], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
        $said = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);
        $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => $line !== ''));
        $sent[$hold] = ps_answer($lines) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
    }

    $check('[PS18] ★ on a run, held empty: a change of the run\'s receiver\'s topic owes it nothing, the job posts nothing, the copy holds no receiver, nothing counted', [
        $sent['1']['run'] ?? $sent['1'], $sent['1']['owed'] ?? null, $sent['1']['posted'] ?? null, $sent['1']['job'] ?? null, $sent['1']['copy'] ?? null, $sent['1']['counted'] ?? null,
    ], [true, 0, 0, 'ran', 0, []]);
    $check('[PS18] ★ taken out of the copies, as the seam was: the change is owed to the run\'s receiver and posted to it', [
        $sent['0']['run'] ?? $sent['0'], $sent['0']['owed'] ?? null, $sent['0']['posted'] ?? null, $sent['0']['job'] ?? null,
    ], [true, 1, 1, 'ran']);

    // [PS19] In a process of its own on a run of its own tables, whose first copy is taken after the plugin is made.
    echo "PS19 the payment and shipping plugins' settings blank in the copies\n";
    $process = proc_open([PHP_BINARY, __FILE__, 'child=blanked'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => $line !== ''));
    $blanked = ps_answer($lines) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
    $check('[PS19] ★ on a run, the copy holds the run\'s payment plugin\'s settings blank, and every payment and shipping plugin\'s; every other extension keeps its settings (the component\'s row takes the copies\' folders, [PS21]); the run\'s row keeps its own; nothing counted', [
        $blanked['run'] ?? $blanked, $blanked['copy'] ?? null, $blanked['gateways'] ?? null, $blanked['others'] ?? null, $blanked['kept'] ?? null, $blanked['counted'] ?? null,
    ], [true, '{}', 0, true, true, []]);

    // [PS20] In a process of its own, so its folder's end is seen.
    echo "PS20 the run's log lines in the seam's own folder\n";
    $process = proc_open([PHP_BINARY, __FILE__, 'child=logs'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => $line !== ''));
    $logs = ps_answer($lines) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
    $folder = (string) ($logs['folder'] ?? '');
    $check('[PS20] ★ the holder and the process it started write their lines in the seam\'s folder, which their log_path names; the site\'s log folder holds neither; the folder is gone once the holder ended', [
        str_starts_with(basename($folder), 'alfa-process-seam-log-'), ($logs['log_path'] ?? null) === $folder, ($logs['adopter']['folder'] ?? null) === $folder,
        $logs['kept'] ?? $logs, $logs['site'] ?? null, $folder !== '' && !file_exists($folder),
    ], [true, true, true, [true, true], [false, false], true]);

    // [PS21] In a process of its own: a sealed save of a product's image, and the shop's upload folder read around it.
    echo "PS21 the copies' folders\n";
    $shopUploads = rtrim(JPATH_ROOT, '/') . '/' . ltrim((string) \Joomla\CMS\Component\ComponentHelper::getParams('com_alfa')->get('media_save_location', '/images/commerce'), '/');
    $listing = static function (string $folder): array {
        if (!is_dir($folder)) {
            return [];
        }

        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = $file->getPathname() . ':' . $file->getSize();
        }

        sort($files);

        return $files;
    };
    $shopBefore = $listing($shopUploads);
    $process = proc_open([PHP_BINARY, __FILE__, 'child=image'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, getcwd());
    $said = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);
    $lines = array_values(array_filter(preg_split('~\r\n|\r|\n~', trim($said)) ?: [], static fn (string $line): bool => str_starts_with($line, '{')));
    $image = ps_answer($lines) ?: ['said' => substr(trim($said . ' ' . $errors), 0, 400)];
    [$upload, $store] = (array) ($image['folders'] ?? ['', '']) + ['', ''];
    $check('[PS21] ★ the copies\' own upload folder and download store, under the site\'s tmp, taken by the media code and the store; the image saved there, the shop\'s upload folder untouched; both gone once the process ended', [
        str_starts_with((string) $upload, rtrim(JPATH_ROOT, '/') . '/tmp/' . ProcessSeam::FOLDERS), ($image['upload root'] ?? null) === $upload, ($image['store'] ?? null) === $store,
        $image['saved'] ?? $image, str_starts_with((string) ($image['file'] ?? ''), $upload . '/'),
        $listing($shopUploads) === $shopBefore, array_values(array_filter([(string) $upload, (string) $store], 'file_exists')),
    ], [true, true, true, true, true, true, []]);
}

echo "\nprocess seam: {$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

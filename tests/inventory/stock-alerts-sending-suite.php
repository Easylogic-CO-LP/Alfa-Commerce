<?php

/**
 * BACK-IN-STOCK ALERTS, SENT: A RISE OF A PRODUCT'S STOCK QUEUES ITS WAITING REQUESTS' E-MAILS, AND EACH IS HANDED TO
 * THE SHOP'S MAILER ONCE.
 *
 * The stock's one writer tells every move of a unit's available quantity (InventoryService::tellStock()); a rise owes
 * the unit's waiting requests their e-mails (StockAlerts::owe()): the unit's job stock.alerts, once the unit can be
 * bought, writes one e-mail a request (stock.alert_email), which sends it with the shop's mailer and marks the request
 * sent. Mail is off for the run, as MailOff keeps it for every suite: nothing leaves.
 *
 *   [SN1] ★ a rise of a unit somebody waits for queues the unit's job, one for the unit however often it rises; a fall,
 *         or a rise of a unit nobody waits for, queues nothing. In memory, where the background work's statements
 *         (MySQL's) cannot be written: the rise asks for the job, and the refusal of its write never stops the stock
 *         change; the line it logs names the product.
 *   [SN2] ★ the job reads the unit: not sellable while out of stock, sellable once it is; its waiting requests oldest
 *         first, never one already sent or one of another unit. On a site: run while the unit cannot be bought it
 *         writes nothing; once it can, one e-mail for each waiting request.
 *   [SN3] ★ the e-mail with sending mail off (the site's setting, as MailOff sets it): not handed to the mailer, the
 *         task's unit failed with the reason, the request waits.
 *   [SN4] ★ the e-mail with sending mail on: composed and handed to the shop's mailer once, to one recipient, its
 *         subject the product's name in the request's language (MailOff's stand-in refuses it as Joomla's mailer does
 *         with mail off); the request's unsubscribe secret kept as its hash before; the request still waits, as nothing
 *         was sent. A request already sent, or deleted, is owed nothing: nothing handed over.
 *   [SN5] ★ no address in any log line of the run, nor in the background work's records (the tasks' history, errors
 *         and data).
 *   [SN6] ★ how a request ends: the e-mail's link deletes the request it was made for and no other, and says so; opened
 *         again, or with a secret nobody was sent, it deletes nothing and says the request is deleted already. The
 *         daily cleanup deletes the requests sent longer ago than Options keep them (30 days with nothing saved),
 *         never one that waits, however old. A deleted account's requests go, those made with its address too; a
 *         removed variant's go, the product's others stay; a deleted product's go with its other records.
 *
 * The run is on tables of its own (harness IsolatedRun): SQLite in memory in the repository, the site's MySQL under a
 * prefix of its own on an installed copy; the component's tables from its install SQL, the run's log lines in a folder
 * of its own, read for [SN5], and dropped at its end. The e-mail's task runs on a task row of the suite's own, as the
 * runner would run it (a TaskRun of that row).
 *
 *   php tests/inventory/stock-alerts-sending-suite.php joomla=<docroot>     (from the repository)
 *   cd <docroot> && php administrator/components/com_alfa/tests/inventory/stock-alerts-sending-suite.php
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
    $options[ltrim($name, '-')] = $value;
}

$docroot = rtrim((string) ($options['joomla'] ?? getcwd()), '/');
$component = \dirname(__DIR__, 2);
$installed = !is_dir($component . '/administrator/src');
$adminSrc = $installed ? $component . '/src' : $component . '/administrator/src';
$siteSrc = $installed ? $docroot . '/components/com_alfa/src' : $component . '/site/src';
$installSql = $installed ? $component . '/sql/install.mysql.utf8.sql' : $component . '/administrator/sql/install.mysql.utf8.sql';
$adminLanguage = $installed ? $docroot . '/administrator/language/en-GB/com_alfa.ini' : $component . '/administrator/languages/en-GB/com_alfa.ini';

if (!is_file($docroot . '/libraries/bootstrap.php')) {
    fwrite(STDERR, "No Joomla under {$docroot}: run from a docroot, or pass joomla=<docroot>.\n");
    exit(2);
}

$pass = 0;
$fail = 0;
$check = static function (string $label, mixed $got, mixed $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$label}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$label}\n        got  " . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        . "\n        want " . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
};

echo "Back-in-stock alerts, sent\n" . str_repeat('=', 70) . "\n";

$settings = ['secret' => 'stock-alerts-sending-suite', 'live_site' => '', 'debug' => false, 'session_handler' => 'none',
    'lifetime' => 15, 'offset' => 'UTC', 'caching' => 0, 'cache_handler' => 'file', 'error_reporting' => 'default',
    'sitename' => 'Shop', 'access' => 1, 'session_metadata' => false, 'mailfrom' => 'test@easylogic.gr', 'fromname' => 'Shop'];

$_SERVER['HTTP_HOST'] = 'shop.example';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['PHP_SELF'] = '/administrator/index.php';

define('_JEXEC', 1);
define('JPATH_BASE', $docroot . '/administrator');
require $docroot . '/administrator/includes/defines.php';
require JPATH_LIBRARIES . '/bootstrap.php';
define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Administrator', $adminSrc);
\JLoader::registerNamespace('Alfa\\Component\\Alfa\\Site', $siteSrc);
require_once \dirname(__DIR__) . '/harness/IsolatedRun.php';

use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\Task\StockAlertEmail;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\StockAlertsJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\StockAlertsTidyJob;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskFailure;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskRun;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Site\Controller\StockalertController;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\Input\Input;

$run = IsolatedRun::start(docroot: $docroot, installed: $installed, word: 'zstockalert', settings: $settings);
// The component's tables the arms reach: the requests, the products, the background work and what it reads (the
// declarations of work, the runner's slot, the stock's holds and the outgoing notifications' consumers).
$run->componentTables(installSql: $installSql, tables: [
    'alfa_stock_alerts', 'alfa_items', 'alfa_item_combinations', 'alfa_tasks', 'alfa_work_declarations', 'alfa_task_slots',
    'alfa_inventory_integrity_holds', 'alfa_inventory_stock', 'alfa_inventory_locations', 'alfa_outbound_consumers', 'alfa_meta',
]);
$db = $run->db;

if (!$db instanceof \Joomla\Database\DatabaseDriver) {
    fwrite(STDERR, "The run's database is not one of Joomla's drivers.\n");
    exit(2);
}

if (!$run->onSite) {
    // In memory there is no site: the two tables of Joomla's the e-mail reads, the shop's languages and the
    // administrator's template styles (where its layout's overrides are), made with nothing an arm would read.
    $db->setQuery('CREATE TABLE `#__languages` (`lang_id` INTEGER PRIMARY KEY, `asset_id` INTEGER, `lang_code` VARCHAR(7), `title` VARCHAR(50), `title_native` VARCHAR(50), `sef` VARCHAR(50), `image` VARCHAR(50), `description` VARCHAR(512), `metakey` TEXT, `metadesc` TEXT, `sitename` VARCHAR(1024), `published` INTEGER, `access` INTEGER, `ordering` INTEGER)' . $run->options)->execute();
    // The shop's stock rule reads MySQL's LEAST and GREATEST: SQLite's words for them, NULL when a value is NULL. PDO
    // hands a PHP function an integer's low 32 bits: the cap the rule writes for a unit with no maximum, 4294967295,
    // arrives as -1 and is read back as the cap (no figure of the arms is -1).
    $connection = $db->getConnection();

    if (!$connection instanceof \PDO) {
        fwrite(STDERR, "The run's SQLite is not reached through PDO.\n");
        exit(2);
    }

    $values = static fn (array $given): array => array_map(static fn (mixed $value): mixed => $value === -1 ? 4294967295 : $value, $given);
    $connection->sqliteCreateFunction('LEAST', static fn (mixed ...$given): mixed => \in_array(null, $given, true) ? null : min($values($given)), -1);
    $connection->sqliteCreateFunction('GREATEST', static fn (mixed ...$given): mixed => \in_array(null, $given, true) ? null : max($values($given)), -1);
    $db->setQuery('CREATE TABLE `#__template_styles` (`id` INTEGER PRIMARY KEY, `template` VARCHAR(50), `client_id` INTEGER, `home` VARCHAR(7), `title` VARCHAR(255), `inheritable` INTEGER, `parent` VARCHAR(50), `params` TEXT)' . $run->options)->execute();
}

$run->siteTables();
// The shop's one content language, English, in the run's languages (made empty on a site, by the suite in memory).
$db->setQuery('INSERT INTO `#__languages` (`lang_id`, `asset_id`, `lang_code`, `title`, `title_native`, `sef`, `image`, `description`, `metakey`, `metadesc`, `sitename`, `published`, `access`, `ordering`)'
    . " VALUES (1, 0, 'en-GB', 'English', 'English', 'en', 'en_gb', '', '', '', '', 1, 1, 1)")->execute();
$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$strings = new ReflectionProperty(Language::class, 'strings');
$strings->setValue($app->getLanguage(), array_map(
    static fn (string $text): string => str_replace('\\"', '"', $text),
    parse_ini_file($adminLanguage, false, INI_SCANNER_RAW) ?: [],
) + $strings->getValue($app->getLanguage()));
// Mail off for the run, as MailOff keeps it (IsolatedRun engaged it): the application is told too. The component's log
// lines go to the run's log folder.
$app->set('mailonline', false);
\Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog::register();

// The shop: it sells online, the store e-mail the address replies go to.
IsolatedRun::components([
    'com_alfa' => new ComponentRecord(['id' => 1, 'option' => 'com_alfa', 'enabled' => 1,
        'params' => json_encode(['catalogue_only' => 0, 'stock_action' => 1, 'backorder' => 'deny', 'min_qty' => 0, 'store_email' => 'test@easylogic.gr', 'store_name' => 'Shop'])]),
]);

// Two products without variants, tracked, out of stock (7 and 8), and one nobody waits for (9). Two requests wait for
// 7, one was sent already, one waits for 8; the addresses are the test mailbox's, and nothing is sent to it.
// Their names in English, the shop's one language: its table of the products' English texts, its name alone.
$db->setQuery('CREATE TABLE `#__alfa_items_en_gb` (`id_item` INTEGER PRIMARY KEY, `name` TEXT)' . $run->options)->execute();

foreach ([7, 8, 9] as $itemId) {
    $db->setQuery('INSERT INTO `#__alfa_items` (`id`, `state`, `manage_stock`, `stock`, `available_quantity`, `id_category_default`, `created`, `modified`)'
        . " VALUES ({$itemId}, 1, 1, 0, 0, 0, '2026-12-01 00:00:00', '2026-12-01 00:00:00')")->execute();
    $db->setQuery("INSERT INTO `#__alfa_items_en_gb` (`id_item`, `name`) VALUES ({$itemId}, 'Coat {$itemId}')")->execute();
}

$alert = static function (int $itemId, string $email) use ($db): int {
    $row = (object) [
        'id_item' => $itemId, 'id_combination' => 0, 'email' => $email, 'id_user' => 0, 'language' => 'en-GB',
        'ip_hash' => str_repeat('a', 64), 'created' => '2026-12-10 10:00:00', 'waiting' => 1,
    ];
    $db->insertObject('#__alfa_stock_alerts', $row, 'id');

    return (int) $row->id;
};
$first = $alert(7, 'test@easylogic.gr');
$second = $alert(7, 'test+second@easylogic.gr');
$sent = $alert(7, 'test+sent@easylogic.gr');
(new StockAlerts($db))->markSent(id: $sent, now: '2026-12-11 10:00:00');
$other = $alert(8, 'test@easylogic.gr');

$inventory = (new ReflectionClass(InventoryService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(InventoryService::class, 'db'))->setValue($inventory, $db);
$tell = static function (int $itemId, float $delta) use ($inventory): string {
    try {
        (new ReflectionMethod(InventoryService::class, 'tellStock'))->invoke($inventory, $itemId, 0, $delta);

        return 'told';
    } catch (\Throwable $e) {
        return 'threw ' . $e::class;
    }
};
$work = static fn (string $handler): array => array_map(
    static fn (array $row): array => ['scope' => (string) $row['scope_key'], 'state' => (string) $row['state'], 'payload' => json_decode((string) $row['payload'], true)],
    (array) $db->setQuery('SELECT scope_key, state, payload FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE handler = ' . $db->quote($handler) . ' AND scope_key IS NOT NULL ORDER BY id')->loadAssocList(),
);
$logs = static function () use ($app): string {
    $text = '';

    foreach (glob(rtrim((string) $app->get('log_path'), '/') . '/*') ?: [] as $file) {
        $text .= (string) file_get_contents($file);
    }

    return $text;
};

// ── SN1 ─────────────────────────────────────────────────────────────────────
echo "SN1 a rise queues the unit's job\n";
$told = [$tell(7, 5.0), $tell(7, 2.0), $tell(8, -1.0), $tell(9, 3.0)];

if ($run->onSite) {
    $check('[SN1] ★ two rises of product 7 queue one job for it; a fall of 8 and a rise of 9, which nobody waits for, queue none', [$told, $work(StockAlertsJob::NAME)], [
        ['told', 'told', 'told', 'told'],
        [['scope' => '7:0', 'state' => Tasks::STATE_PENDING, 'payload' => ['item' => 7, 'combination' => 0]]],
    ]);
} else {
    $check('[SN1] ★ in memory: the rises of 7 ask for its job, whose write SQLite refuses; the stock change goes on, the line names product 7 and no address; 8 and 9 ask for none', [
        $told,
        substr_count($logs(), 'Back-in-stock requests of product #7 were not queued'),
        substr_count($logs(), 'Back-in-stock requests of product #8') + substr_count($logs(), 'Back-in-stock requests of product #9'),
    ], [['told', 'told', 'told', 'told'], 2, 0]);
}

// ── SN2 ─────────────────────────────────────────────────────────────────────
echo "SN2 the job: the unit, its requests, one e-mail each\n";
$alerts = new StockAlerts($db);
$job = new StockAlertsJob();
$step = static function () use ($job): array {
    $chunk = $job->chunk(run: new JobRun(id: 0, handler: StockAlertsJob::NAME, scopeKey: '7:0', payload: ['item' => 7, 'combination' => 0], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite'), units: 50);

    return ['finished' => $chunk->finished, 'result' => json_decode((string) $chunk->result, true)];
};
$emails = static fn (): array => array_map(
    static fn (array $row): int => (int) ($row['payload']['alert'] ?? 0),
    $work(StockAlertEmail::NAME),
);
$outOfStock = $alerts->sellable(itemId: 7, combinationId: 0);
$whileOut = $run->onSite ? [$step(), $emails()] : null;
// Product 7 in stock: five on the shelf of the shop's one location, its figures saying so.
$db->setQuery("INSERT INTO `#__alfa_inventory_locations` (`id`, `title`, `state`) VALUES (1, 'Shelf', 1)")->execute();
$db->setQuery('INSERT INTO `#__alfa_inventory_stock` (`item_id`, `combination_id`, `location_id`, `quantity`, `reserved_quantity`) VALUES (7, 0, 1, 5, 0)')->execute();
$db->setQuery('UPDATE `#__alfa_items` SET `stock` = 5, `available_quantity` = 5 WHERE `id` = 7')->execute();
$check('[SN2] ★ product 7 out of stock is not sellable, in stock it is; its waiting requests oldest first, not the one sent nor 8\'s', [
    $outOfStock,
    $alerts->sellable(itemId: 7, combinationId: 0),
    $alerts->waitingAfter(itemId: 7, combinationId: 0, afterId: 0, limit: 50),
    $alerts->waitingAfter(itemId: 7, combinationId: 0, afterId: $first, limit: 50),
], [false, true, [$first, $second], [$second]]);

if ($run->onSite) {
    // Written outside a transaction, each e-mail runs as it is written, mail off: it fails, and the request waits.
    $check('[SN2] ★ the job: out of stock, nothing written; in stock, one e-mail for each of the two waiting requests', [$whileOut, $step(), $emails()], [
        [['finished' => true, 'result' => ['written' => 0, 'sellable' => false]], []],
        ['finished' => true, 'result' => ['written' => 2, 'sellable' => true]],
        [$first, $second],
    ]);
} else {
    echo "  SKIP  [SN2] the job's e-mails on MySQL need a site (the background work's statements): run the installed copy\n";
}

// ── SN3 ─────────────────────────────────────────────────────────────────────
echo "SN3 the e-mail, mail off\n";
// The connection the task's own records are written on: the run's, or in memory the run's SQLite said once more in
// SQLite's words for the one statement of MySQL the run's driver leaves (a lease's end, some seconds on).
$taskDb = $db;

if (!$run->onSite) {
    $taskDb = new class (['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => $db->getPrefix()]) extends \Joomla\Database\Sqlite\SqliteDriver {
        public function replacePrefix($sql, $prefix = '#__')
        {
            return (string) preg_replace(
                ['/DATE_ADD\(UTC_TIMESTAMP\(3\), INTERVAL (\d+) SECOND\)/', '/\bUTC_TIMESTAMP\b(\(\d*\))?/'],
                ["strftime('%Y-%m-%d %H:%M:%f', 'now', '+$1 seconds')", "strftime('%Y-%m-%d %H:%M:%f', 'now')"],
                (string) parent::replacePrefix($sql, $prefix),
            );
        }
    };
    (new ReflectionProperty(\Joomla\Database\DatabaseDriver::class, 'connection'))->setValue($taskDb, $db->getConnection());
}

// A task row of the suite's own for a request's e-mail, running under a lease, as the runner hands it to the handler.
$taskOf = static function (int $alertId) use ($db, $taskDb): TaskRun {
    $row = (object) [
        'type' => Tasks::TYPE_SINGLE, 'handler' => StockAlertEmail::NAME, 'state' => Tasks::STATE_RUNNING, 'subject_type' => 'item',
        'subject_id' => 7, 'payload' => json_encode(['alert' => $alertId]), 'run_after' => '2026-12-14 10:00:00.000',
        'lease_owner' => 'stockalertsuite' . $alertId, 'lease_until' => '2099-01-01 00:00:00.000', 'owner' => 'com_alfa',
        'created_at' => '2026-12-14 10:00:00.000000', 'updated_at' => '2026-12-14 10:00:00.000', 'batch' => '',
    ];
    $db->insertObject(Tasks::TABLE, $row, 'id');

    return new TaskRun($taskDb, (array) $row, (string) $row->lease_owner, 'suite', 0, []);
};
$ran = static function (TaskRun $task): array {
    try {
        (new StockAlertEmail())->run($task);

        return ['ended' => 'done', 'history' => array_map(static fn (array $entry): array => [$entry['unit'] ?? null, $entry['outcome'] ?? null], $task->history())];
    } catch (TaskFailure $failure) {
        return ['ended' => $failure->kind, 'history' => array_map(static fn (array $entry): array => [$entry['unit'] ?? null, $entry['outcome'] ?? null], $task->history())];
    } catch (\Throwable $e) {
        return ['ended' => 'threw ' . $e::class . ': ' . $e->getMessage(), 'history' => []];
    }
};
$waiting = static fn (): array => array_map('intval', (array) $db->setQuery('SELECT id FROM `#__alfa_stock_alerts` WHERE `waiting` = 1 ORDER BY id')->loadColumn());
$check('[SN3] ★ mail off: the unit failed, the task failed for good, nothing handed to the mailer, the request waits', [$ran($taskOf($first)), MailOff::refused(), \in_array($first, $waiting(), true)], [
    ['ended' => TaskFailure::FAILED, 'history' => [['alert:' . $first, TaskRun::FAILED]]],
    [],
    true,
]);

// ── SN4 ─────────────────────────────────────────────────────────────────────
echo "SN4 the e-mail, mail on: handed to the mailer once\n";
// Sending mail on in the run's configuration: MailOff's stand-in still refuses every message, as Joomla's mailer does
// with mail off, and keeps its subject and how many it was addressed to.
$app->set('mailonline', true);
$handed = $ran($taskOf($first));
$check('[SN4] ★ one message handed over for the request, to one recipient, its subject the product\'s name on a site; refused by the mailer, so retried, the request still waiting', [
    $handed,
    \count(MailOff::refused()),
    // Its subject in the request's language: the component's words, which Joomla reads from the site's language folder,
    // so on a site; in memory the docroot's folder holds whatever copy it holds, or none, and only the recipients count.
    (bool) preg_match($run->onSite ? "/: 'Available again: Coat 7' to 1 recipients/" : "/' to 1 recipients/", (string) (MailOff::refused()[0] ?? '')),
    \in_array($first, $waiting(), true),
], [
    ['ended' => TaskFailure::RETRY, 'history' => [['alert:' . $first, TaskRun::FAILED]]],
    1,
    true,
    true,
]);
$check('[SN4] ★ the unsubscribe secret is kept as its hash before the e-mail goes', (string) $db->setQuery('SELECT token FROM `#__alfa_stock_alerts` WHERE id = ' . $first)->loadResult(), StockAlerts::tokenOf(StockAlerts::unsubscribeSecret(id: $first, secret: 'stock-alerts-sending-suite')));
$db->setQuery('DELETE FROM `#__alfa_stock_alerts` WHERE `id` = ' . $second)->execute();
$check('[SN4] ★ a request already sent, and one deleted meanwhile, are owed nothing: nothing more handed over', [$ran($taskOf($sent)), $ran($taskOf($second)), \count(MailOff::refused())], [
    ['ended' => 'done', 'history' => []],
    ['ended' => 'done', 'history' => []],
    1,
]);

// ── SN5 ─────────────────────────────────────────────────────────────────────
echo "SN5 no address in a log or a task\n";
$records = (string) json_encode($db->setQuery('SELECT payload, history, last_error FROM ' . $db->quoteName(Tasks::TABLE))->loadAssocList());
$check('[SN5] ★ the run\'s log lines, its background work\'s records and what the mailer was told hold no address', [
    str_contains(strtolower($logs()), 'easylogic.gr'),
    str_contains(strtolower($records), 'easylogic.gr'),
    str_contains(strtolower(implode("\n", MailOff::refused())), 'easylogic.gr'),
], [false, false, false]);

// ── SN6 ─────────────────────────────────────────────────────────────────────
echo "SN6 how a request ends\n";
$db->setQuery('DELETE FROM `#__alfa_stock_alerts`')->execute();
$service = new StockAlerts($db);
$ids = static fn (): array => array_map('intval', $db->setQuery('SELECT id FROM `#__alfa_stock_alerts` ORDER BY id')->loadColumn());
$days = static fn (int $days): string => gmdate('Y-m-d H:i:s', time() - $days * 86400);
// The link opened: the site's controller on this process's application, its answer as it would be shown.
$open = static function (string $secret) use ($app): array {
    $input = new Input(['option' => 'com_alfa', 'task' => 'stockalert.unsubscribe', 'token' => $secret]);
    $controller = new StockalertController([], null, $app, $input);
    $controller->execute('unsubscribe');

    return [(new ReflectionProperty(BaseController::class, 'message'))->getValue($controller), (new ReflectionProperty(BaseController::class, 'redirect'))->getValue($controller) !== null];
};
$mailed = $alert(7, 'test@easylogic.gr');
$kept = $alert(8, 'test@easylogic.gr');

foreach ([$mailed, $kept] as $id) {
    $service->keepToken(id: $id, secret: StockAlerts::unsubscribeSecret(id: $id, secret: 'stock-alerts-sending-suite'));
}

$link = StockAlerts::unsubscribeSecret(id: $mailed, secret: 'stock-alerts-sending-suite');
$check('[SN6] ★ the e-mail\'s link: a secret nobody was sent, and none, delete nothing; the right one deletes its request alone; opened again, deleted already', [
    $open(str_repeat('a', 64)), $open(''), $ids(), $open($link), $ids(), $open($link), $ids(),
], [
    ['COM_ALFA_STOCK_ALERT_DELETED_BEFORE', true], ['COM_ALFA_STOCK_ALERT_DELETED_BEFORE', true], [$mailed, $kept],
    ['COM_ALFA_STOCK_ALERT_DELETED', true], [$kept], ['COM_ALFA_STOCK_ALERT_DELETED_BEFORE', true], [$kept],
]);

// Sent 31 and 29 days ago, and one that waits since a year.
$old = $alert(7, 'test+old@easylogic.gr');
$recent = $alert(7, 'test+recent@easylogic.gr');
$db->setQuery('UPDATE `#__alfa_stock_alerts` SET `created` = ' . $db->quote($days(365)) . ' WHERE `id` = ' . $kept)->execute();
$service->markSent(id: $old, now: $days(31));
$service->markSent(id: $recent, now: $days(29));
$tidy = new StockAlertsTidyJob();
$bite = static fn (): JobRun => new JobRun(id: 0, handler: StockAlertsTidyJob::NAME, scopeKey: '', payload: [], checkpoint: null, doneUnits: 0, totalUnits: 0, trigger: 'suite');
$first = [$tidy->total($bite()), StockAlerts::keepDays()];
$chunk = $tidy->chunk($bite(), 1);
$again = $tidy->chunk($bite(), 1);
$check('[SN6] ★ the cleanup, with nothing saved in Options: the one sent 31 days ago goes, the one sent 29 days ago and the one that waits for a year stay; a full bite asks for another', [
    $first, [$chunk->units, $chunk->finished], [$again->units, $again->finished], $ids(), $tidy->policy()->everyMinutes,
], [[1, 30], [1, false], [0, true], [$kept, $recent], 1440]);
ComponentHelper::getParams('com_alfa')->set('stock_alert_keep_days', 10);
$check('[SN6] ★ kept the days Options say: with 10, the one sent 29 days ago goes', [StockAlerts::keepDays(), $tidy->chunk($bite(), 50)->units, $ids()], [10, 1, [$kept]]);

// An account's requests: one made signed in with another address, one made signed out with the account's, in capitals
// as the account holds it; another customer's stays. A variant's: its own go, the product's own request stays.
$db->setQuery('DELETE FROM `#__alfa_stock_alerts`')->execute();
$signedIn = $alert(7, 'test+other@easylogic.gr');
$db->setQuery('UPDATE `#__alfa_stock_alerts` SET `id_user` = 42 WHERE `id` = ' . $signedIn)->execute();
$signedOut = $alert(8, 'test+account@easylogic.gr');
$stranger = $alert(8, 'test+stranger@easylogic.gr');
$variant = $alert(9, 'test+variant@easylogic.gr');
$db->setQuery('UPDATE `#__alfa_stock_alerts` SET `id_combination` = 91 WHERE `id` = ' . $variant)->execute();
$whole = $alert(9, 'test+whole@easylogic.gr');
$nobody = $service->forgetCustomer(userId: 0, email: 'test+stranger@easylogic.gr');
$account = $service->forgetCustomer(userId: 42, email: 'Test+Account@easylogic.gr');
$left = $ids();
$service->forgetCombinations(itemId: 9, combinationIds: [0]);
$none = $ids();
$service->forgetCombinations(itemId: 9, combinationIds: [91, 92]);
$check('[SN6] ★ a deleted account\'s requests go, those made with its address too, and no other; a removed variant\'s go, the product\'s own stays', [
    $nobody, $account, $left, $none, $ids(),
], [0, 2, [$stranger, $variant, $whole], [$stranger, $variant, $whole], [$stranger, $whole]]);
$source = static fn (string $file): string => (string) file_get_contents($adminSrc . '/' . $file);
$check('[SN6] the deletes ask for it: the account\'s, the product\'s with its other records, the variants\' with their settings; the runner owes the cleanup', [
    str_contains($source('Service/Customer/AccountDeletion.php'), '->forgetCustomer(userId: $userId, email: $email)'),
    str_contains($source('Model/ItemModel.php'), "StockAlerts::TABLE => 'id_item',"),
    str_contains($source('Helper/ItemFieldsAdminHelper.php'), '->forgetCombinations(itemId: $itemId, combinationIds: $deletedIds)'),
    ((new ReflectionMethod(Runner::class, 'coreHandlers'))->invoke(null)[StockAlertsTidyJob::NAME] ?? null) === StockAlertsTidyJob::class,
], [true, true, true, true]);

echo str_repeat('-', 70) . "\n{$pass} passed, {$fail} failed\n";
exit($fail === 0 ? 0 : 1);

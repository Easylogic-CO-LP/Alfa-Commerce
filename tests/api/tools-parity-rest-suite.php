<?php

/**
 * The System and Tools screens' buttons over REST, each run by the code the button runs: the document types and series,
 * and (as each part of the work lands) the Background screen's actions, the outgoing notifications, the tools, the media
 * tool, the dashboard, Alfa's extensions and the inventory audit.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. A request in another process
 * reads only what is committed, so the fixtures are committed: a document type of the run's own (informational, not a
 * core type, no provider), the series the run makes over REST, and tasks of the run's own written as the work writes
 * them (a failed single of a work no handler has, a failed job of an extension that does not exist, and a job of the
 * same work waiting until 2999). While the job waits again every tick is paused (runner.paused_until, put back after),
 * so no runner takes it between two requests. Everything is removed by id on every exit path, and the tasks needing
 * attention are counted again after.
 *
 *   [TP1]  ★ document types: listed; one of the run's edited (its colour) and unpublished by PATCH, as its form and the
 *          list's Unpublish; a core type's delete refused (409, kept); the run's deleted (204, gone); Sync providers by
 *          POST documenttypes/sync answers meta.sync (registered, errors by provider). ★ Whether a type's documents name
 *          the document they correct is its family's: requires_original reads required for a credit type and no for
 *          any other, and a definition that declares otherwise is refused
 *   [TP2]  ★ document series: made by POST (201, Location), read with positions an object, its places' texts written
 *          by language and kept by a PATCH that leaves them out; listed by its type and its code with its documents'
 *          count; a sort the list does not offer refused (400); unpublished by PATCH; deleted (204, gone)
 *   [TP3]  ★ the Background screen's actions on tasks of the run's own: Resend and Run again of a single whose work
 *          offers neither refused (409, kept failed); Mark resolved without a reason refused at /reason (422), with one
 *          200 resolved with meta.message (a key the body does not take a warning), again 409; the list's Delete of a
 *          finished entry 204, again 404, of one still waiting 409 (kept); Retry of a failed job while another job of
 *          the same work waits refused (409, kept failed), then 200 back in the queue; Cancel without a reason 422 at
 *          /reason, with one 200 cancelled
 *   [TP4]  ★ Outgoing notifications, on an extension's consumer of the run's own (kind plugin) with a change given up,
 *          one waiting out its wait and one sent: the consumers listed and read as the card shows them (404 for none);
 *          the changes listed as the screen (waiting first, then given up, then finished), by consumer and by kind (an
 *          unknown kind or consumer 400), read one by one; Try again now on the change given up 200 back in the queue,
 *          on the sent one 409; the card's Retry and Discard with meta.retry and meta.discard; Pause and Resume with
 *          the screen's sentence; Delete of a waiting change 409 (kept), of the sent one 204, again 404; every route
 *          asks Use Maintenance Tools on the API routes page
 *   [TP5]  ★ the tools, through the registry their buttons run: listed as their cards show them (how each runs, whether
 *          it changes the shop; the price check a page of its own); the price index check, which only reads, run with
 *          no key; refused at their pointers: no action, a tool no one lists, the price check's page, an owner that does
 *          not list it, a tool that changes the shop with no key, a step with no place to start; Delete finished tasks
 *          (the hourly prune's own rules) planned and stepped to its end, a fresh key each request, a key used again
 *          409; the gallery's missing thumbnails 202 with the job it queued (Location the task's full address, as a
 *          record's), deleted before any tick;
 *          every route asks Use Maintenance Tools on the API routes page
 *   [TP6]  ★ the price check: where it stands (its state, its sections when a result is kept); a section's findings a
 *          page at a time with meta.total, a section the check does not have 400; Check again 202 with the run due now
 *          (Location its task, meta.message the page's sentence), the run deleted before any tick, one already waiting
 *          joined and kept; every route asks Super User on the API routes page
 *   [TP7]  ★ Tools > Media, on rows and a file of the run's own (two rows of a product that does not exist, a row of a
 *          live product, none with its file, and an upload file no row names): the rows by status (orphan, missing)
 *          and the untracked files listed as the screen lists them, a status or a sort it does not offer 400; Delete of
 *          one row 204, again 404; the untracked file deleted by its path (no paths 422 at /paths); Delete all of the
 *          orphans and of the rows whose file is missing, each run only when the shop holds none of its own (said
 *          when it holds some), a kind it does not have 422 at /kind; every route asks Use Maintenance Tools
 *   [TP8]  ★ the Dashboard as it reads for the run's user: its figures, its checks (the figures first, the price check
 *          among them), its tiles; Check again on the price check's tile 202, joining the run TP6 asked for (Location
 *          its task), a tile the user does not see 404; Update all 202, every check asked for, none failed, the runs it
 *          queued deleted before any tick and its record put back; every route asks nothing beyond the API's sign-in
 *   [TP10] ★ Tools > Extensions: listed as the screen lists them (each row with what Clear Data can do with it; meta
 *          busy, may clear, may remove, the words a clear asks); Clear Data with no ids nor words 422 at /ids and
 *          /phrase, with the wrong words 422 at /phrase; Clear Data, Remove extension only and Remove extension and
 *          its data of Alfa Commerce itself each answer it refused (the screen does not list it), with the screen's
 *          sentence, and it stays installed; Try loading again of a row no failed load marks 200, of one the screen
 *          does not list 404; every route asks Use Maintenance Tools on the API routes page
 *   [TP11] ★ the stock check: where it stands, a section's findings a page at a time (a section it does not have
 *          400); Check again 202 with the run due now (Location its task), the run deleted before any tick, one already
 *          waiting joined and kept; Repair figures, Repair all, Write off, Resolve an order line and Serve an order
 *          first refused before anything is written, each at its pointer: a product, a line, an order that do not
 *          exist, values missing, a reason too long; Repair all of a product that does not exist stopped at it with
 *          nothing repaired; every route asks Super User on the API routes page
 *   [TP13] an inventory location's capabilities read as a list, in the list as in the record, the same list
 *   [TP14] ★ an extension's route takes the API's own Accept header: a route that answers plain JSON, and one that
 *          answers other bytes (text/csv), are put on the router taking their own format and application/vnd.api+json;
 *          Joomla's own negotiation, over the formats the router holds, gives application/vnd.api+json to that header
 *          (no 406), the route's own format to its own header, to any type and to no header, and none (406) to a type
 *          neither takes; each answers in its own format whichever it was asked for (json, text/csv); a JSON:API route
 *          takes JSON:API alone, as every core address does
 *   [TP12] ★ every tools and Dashboard route the API routes page lists was asked by the arms above and none answered
 *          a server error; one that did is shown with the reference its answer carries (X-Alfa-Error-Reference) and the
 *          line the shop's error log (com_alfa_errors.php) holds for it
 *   [TP9]  no PHP warning or error in any request; nothing of the run is left: every table holds exactly the rows it
 *          held, counted on a second connection; the one-time keys by their rows: none the run claimed is left, none the
 *          shop still keeps is gone (claiming a key removes claims older than the shop keeps them, said as a note)
 *
 * Run from the site root: php administrator/components/com_alfa/tests/api/tools-parity-rest-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

\defined('_JEXEC') or \define('_JEXEC', 1);
\defined('JPATH_BASE') or \define('JPATH_BASE', getcwd());
\defined('JDEBUG') or \define('JDEBUG', false);

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/administrator/index.php';
$_SERVER['SCRIPT_NAME'] = '/administrator/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/CliSessionRow.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ApiCall.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Administrator\Helper\ActionRegistry;
use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteDeclaration;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRegistrar;
use Alfa\Component\Alfa\Administrator\Service\Card\CoreCardProvider;
use Alfa\Component\Alfa\Administrator\Service\ClearData\ClearDataExtensions;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAuditActions;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Log\ErrorRecorder;
use Alfa\Component\Alfa\Administrator\Service\Media\ThumbnailRecreation;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundDelivery;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAudit;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\OutboundDeliveryJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PriceAuditJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\ThumbnailsRecreateJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAttention;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseFactory;
use Joomla\Router\Route;
use Joomla\Session\SessionInterface;
use Negotiation\Accept;
use Negotiation\Exception\InvalidArgument;
use Negotiation\Negotiator;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
// Joomla's own words, as the administrator loads them when it starts (CMSApplication::loadLibraryLanguage()).
$app->getLanguage()->load('lib_joomla', JPATH_ADMINISTRATOR);
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = (new DatabaseFactory())->getDriver($conf->get('dbtype'), [
    'host' => $conf->get('host'), 'user' => $conf->get('user'), 'password' => $conf->get('password'),
    'database' => $conf->get('db'), 'prefix' => $p,
]);

$pass = 0;
$fail = 0;

function check(string $what, $got, $want): void
{
    global $pass, $fail;

    if ($got === $want) {
        $pass++;
        echo "  ok   {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL {$what}\n    got  ", json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n    want ", json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
}

echo "The System and Tools screens' buttons over REST\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection. */
$census = static function () use ($oracle, $p): array {
    $out = [];

    foreach ($oracle->setQuery("SHOW TABLES LIKE '" . str_replace('_', '\\_', $p) . "%'")->loadColumn() as $table) {
        if (str_contains($table, 'session')) {
            continue;
        }

        $out[$table] = (int) $oracle->setQuery("SELECT COUNT(*) FROM `{$table}`")->loadResult();
    }

    return $out;
};

/**
 * The one-time keys claimed, each user's key with when it was claimed (UTC). Claiming a key also removes claims older
 * than the shop keeps them (ActionRegistry::ONCE_KEEP_DAYS), so the run's own keys may take others' expired claims with
 * them: the table is judged by its rows, not by its count.
 */
$claims = static fn (): array => array_column($oracle->setQuery(
    'SELECT CONCAT(id_user, ' . $oracle->quote(':') . ', key_hash) AS claim, claimed FROM ' . $oracle->quoteName('#__alfa_action_once'),
)->loadAssocList() ?: [], 'claimed', 'claim');

$before = $census();
$claimsBefore = $claims();
$run = 'TP' . strtoupper(bin2hex(random_bytes(3)));
$since = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());
$languages = array_map(static fn (string $tag): string => MultilingualHelper::normaliseTag(tag: $tag), MultilingualHelper::getLanguageTags());
$defaultTag = MultilingualHelper::getDefaultLanguageTag();

/** The language tables of a record kind that hold its names: <table>_<language> with its key and a name column. */
$nameTables = static function (string $table, string $key) use ($db): array {
    return array_values(array_filter($db->setQuery("SHOW TABLES LIKE '" . $db->getPrefix() . str_replace('_', '\\_', $table) . "\\_%'")->loadColumn() ?: [], static function (string $one) use ($db, $key): bool {
        if (!preg_match('/_[a-z]{2,3}_[a-z]{2,3}$/', $one)) {
            return false;
        }

        $columns = $db->setQuery('SHOW COLUMNS FROM ' . $db->quoteName($one))->loadColumn() ?: [];

        return \in_array($key, $columns, true) && \in_array('name', $columns, true);
    }));
};
$typeNames = $nameTables('alfa_document_types', 'id_document_type');

$logs = [];

/** Every answer of the run: its method, its address, its status and the reference a server error's answer carries. */
$answered = [];

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs, &$answered): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];
    $answered[] = [$method, (string) strtok($route, '?'), (int) $answer['status'], (string) ($answer['headers'][strtolower(ErrorRecorder::HEADER)] ?? '')];

    return $answer;
};

// The run's rows, removed by id on every exit path. An empty list skips its statement.
$owned = ['types' => [], 'series' => [], 'tasks' => [], 'pause' => null, 'consumers' => [], 'once' => [], 'meta' => [], 'media' => [], 'files' => []];
$teardown = static function () use (&$owned, $db, $p, $typeNames, $since, $api): void {
    $logged = [];

    // The run's media rows, and its files and folder in the upload folder.
    if ($owned['media'] !== []) {
        $db->setQuery("DELETE FROM `{$p}alfa_media` WHERE id IN (" . implode(',', array_map('intval', $owned['media'])) . ')')->execute();
        $owned['media'] = [];
    }

    foreach (array_reverse($owned['files']) as $path) {
        if (is_file($path)) {
            unlink($path);
        } elseif (is_dir($path)) {
            rmdir($path);
        }
    }

    $owned['files'] = [];

    // The one-time keys the run's tools claimed.
    if ($owned['once'] !== []) {
        $db->setQuery("DELETE FROM `{$p}alfa_action_once` WHERE id_user = " . (int) $api->userId . ' AND key_hash IN ('
            . implode(', ', array_map(static fn (string $key): string => $db->quote(hash('sha256', $key)), $owned['once'])) . ')')->execute();
        $owned['once'] = [];
    }

    // The rows of #__alfa_meta the run's requests wrote (the thumbnails' mode, the Dashboard's last Update all), as
    // they were: none, or the value they held.
    foreach ($owned['meta'] as $name => $before) {
        $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name = " . $db->quote((string) $name))->execute();

        if (\is_string($before)) {
            $db->setQuery("INSERT INTO `{$p}alfa_meta` (name, value) VALUES (" . $db->quote((string) $name) . ', ' . $db->quote($before) . ')')->execute();
        }
    }

    $owned['meta'] = [];

    // The run's consumer: its changes, its row, its notices in the bell and the job that sends its changes.
    foreach (array_map('intval', $owned['consumers']) as $consumer) {
        $db->setQuery('DELETE FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE consumer_id = ' . $consumer)->execute();
        $db->setQuery('DELETE FROM ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' WHERE id = ' . $consumer . ' AND kind = ' . $db->quote(OutboundConsumers::KIND_PLUGIN))->execute();
        $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_notifications') . ' WHERE dedup_key IN ('
            . $db->quote(OutboundConsumers::NOTICE . $consumer) . ', ' . $db->quote(OutboundConsumers::FAULT_NOTICE . $consumer) . ')')->execute();
        $db->setQuery('DELETE FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE scope_key = ' . $db->quote(OutboundDeliveryJob::NAME . ':' . $consumer))->execute();
        OutboundFeed::forget();
    }

    $owned['consumers'] = [];

    if ($owned['tasks'] !== []) {
        $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE id IN (" . implode(',', array_map('intval', $owned['tasks'])) . ')')->execute();
        $owned['tasks'] = [];
        TaskAttention::sync();
    }

    // The runner's pause as it was: none, or the one an update had set.
    if ($owned['pause'] !== null) {
        $db->setQuery("DELETE FROM `{$p}alfa_meta` WHERE name = " . $db->quote(Runner::META_PAUSED))->execute();

        if (\is_string($owned['pause']['before'])) {
            $db->setQuery("INSERT INTO `{$p}alfa_meta` (name, value) VALUES (" . $db->quote(Runner::META_PAUSED) . ', ' . $db->quote($owned['pause']['before']) . ')')->execute();
        }

        $owned['pause'] = null;
    }

    foreach (array_map('intval', $owned['series']) as $series) {
        $db->setQuery("DELETE FROM `{$p}alfa_document_series` WHERE id = {$series}")->execute();
        $logged[] = $series;
    }

    $owned['series'] = [];

    foreach (array_map('intval', $owned['types']) as $type) {
        foreach ($typeNames as $table) {
            $db->setQuery('DELETE FROM ' . $db->quoteName($table) . " WHERE id_document_type = {$type}")->execute();
        }

        $db->setQuery("DELETE FROM `{$p}alfa_document_types` WHERE id = {$type}")->execute();
        $logged[] = $type;
    }

    $owned['types'] = [];

    // What the API's writes wrote to Joomla's action log as the run's user.
    if ($logged !== []) {
        $db->setQuery("DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN (" . implode(',', $logged) . ') AND user_id = ' . (int) $api->userId
            . ' AND log_date >= ' . $db->quote($since))->execute();
    }
};
register_shutdown_function($teardown);

$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);

/** A row of #__alfa_meta a request of the run writes, kept as it was before the first, put back by the teardown. */
$remember = static function (string $name) use (&$owned, $db, $p): void {
    if (!\array_key_exists($name, $owned['meta'])) {
        $owned['meta'][$name] = $db->setQuery("SELECT value FROM `{$p}alfa_meta` WHERE name = " . $db->quote($name))->loadResult();
    }
};
$errors = static fn (array $answer): array => array_map(
    static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''),
    (array) ($answer['json']['errors'] ?? []),
);
$ids = static fn (array $answer): array => array_map(static fn (array $one): int => (int) ($one['id'] ?? 0), (array) ($answer['json']['data'] ?? []));
$count = static fn (string $sql): int => (int) $oracle->setQuery($sql)->loadResult();

try {
    // [TP1] Document types: a type of the run's own, informational, no provider, named in every language.
    $type = (object) ['alias' => 'suite.' . strtolower($run), 'family' => 'informational', 'quantity_pool' => 'none', 'shows_prices' => 0,
        'movement_mode' => 'none', 'corrects' => '', 'requires_buyer_tax_id' => 0, 'stock_effect' => 'none',
        'default_layout' => '', 'icon' => '', 'color' => '', 'ordering' => 0, 'state' => 1, 'is_core' => 0, 'provider' => '', 'provider_version' => '',
        'params' => '{}', 'created' => gmdate('Y-m-d H:i:s'), 'created_by' => 0, 'modified_by' => 0];
    $db->insertObject('#__alfa_document_types', $type, 'id');
    $owned['types'][] = $typeId = (int) $type->id;

    foreach ($typeNames as $table) {
        $db->setQuery('INSERT INTO ' . $db->quoteName($table) . ' (id_document_type, name) VALUES (' . $typeId . ', ' . $db->quote($run . ' type') . ')')->execute();
    }

    $typeRoute = 'v1/alfa/documenttypes/' . $typeId;
    $listed = $ask('GET', 'v1/alfa/documenttypes?list[limit]=100');
    $edited = $ask('PATCH', $typeRoute, ['color' => '#123456', 'state' => 0]);
    // Whether a type's documents name the one they correct, as REST reads it: its family's rule.
    $rules = [];

    foreach ((array) ($listed['json']['data'] ?? []) as $one) {
        $rules[(string) ($one['attributes']['alias'] ?? '')] = (string) ($one['attributes']['requires_original'] ?? '');
    }

    $declared = static function (string $family, string $value): string {
        try {
            return \Alfa\Component\Alfa\Administrator\Service\DocumentTypes\DocumentTypeRegistry::originalRule(family: $family, declared: $value, alias: 'suite.rule');
        } catch (\RuntimeException) {
            return 'refused';
        }
    };
    check('[TP1] ★ requires_original is the family\'s: required for a credit type, no for any other; a definition that says otherwise is refused', [
        $rules[DocumentHelper::TYPE_CREDIT_RECEIPT] ?? null, $rules[DocumentHelper::TYPE_RETAIL_RECEIPT] ?? null, $rules['suite.' . strtolower($run)] ?? null,
        DocumentHelper::requiresOriginal(docType: DocumentHelper::TYPE_CREDIT_RECEIPT), DocumentHelper::requiresOriginal(docType: DocumentHelper::TYPE_RETAIL_RECEIPT),
        $declared('credit', 'required'), $declared('credit', 'optional'), $declared('sales', 'required'), $declared('sales', 'no'),
    ], ['required', 'no', 'no', true, false, 'required', 'refused', 'refused', 'no']);
    $core = $count("SELECT id FROM `{$p}alfa_document_types` WHERE alias = " . $db->quote(DocumentHelper::TYPE_RETAIL_RECEIPT));
    $coreDelete = $ask('DELETE', 'v1/alfa/documenttypes/' . $core);
    $deleted = $ask('DELETE', $typeRoute);
    $namesLeft = array_sum(array_map(static fn (string $table): int => $count('SELECT COUNT(*) FROM ' . $db->quoteName($table) . " WHERE id_document_type = {$typeId}"), $typeNames));
    check('[TP1] ★ a type listed, edited and unpublished by PATCH; a core type\'s delete refused, the run\'s deleted with its names', [
        (int) $listed['status'], \in_array($core, $ids($listed), true),
        (int) $edited['status'], (string) ($attributes($edited)['color'] ?? ''), (int) ($attributes($edited)['state'] ?? -9),
        (int) $coreDelete['status'], ApiCall::errorTitle($coreDelete) !== '', $count("SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE id = {$core}"),
        (int) $deleted['status'], $count("SELECT COUNT(*) FROM `{$p}alfa_document_types` WHERE id = {$typeId}"), $namesLeft,
    ], [200, true, 200, '#123456', 0, 409, true, 1, 204, 0, 0]);

    $synced = $ask('POST', 'v1/alfa/documenttypes/sync');
    check('[TP1] ★ Sync providers: 200, meta.sync names the providers registered and each that could not be read', [
        (int) $synced['status'], \is_array($synced['json']['meta']['sync']['registered'] ?? null), \is_array($synced['json']['meta']['sync']['errors'] ?? null),
        (string) ($synced['json']['meta']['sync']['title'] ?? '') !== '',
    ], [200, true, true, true]);

    // [TP2] Document series: one of the run's, of the retail receipt type, not its default, with the issuer's name the
    // series form requires (the seller its documents print).
    $made = $ask('POST', 'v1/alfa/documentseries', ['doc_type' => DocumentHelper::TYPE_RETAIL_RECEIPT, 'code' => 'S' . $run, 'title' => $run . ' series',
        'prefix' => 'S' . $run . '-', 'padding' => 4, 'next_number' => 1, 'year_scoped' => 0, 'is_default' => 0, 'state' => 1,
        'seller_name' => $run . ' seller']);
    $owned['series'][] = $seriesId = (int) ($made['json']['data']['id'] ?? 0);
    $seriesRoute = 'v1/alfa/documentseries/' . $seriesId;
    // The address a record's Location is given before its route: a task's Location is given the same (TP5).
    $recordLocation = (string) ($made['headers']['location'] ?? '');
    $addressRoot = str_ends_with($recordLocation, $seriesRoute) ? substr($recordLocation, 0, -\strlen($seriesRoute)) : '';
    check('[TP2] ★ made: 201, Location, its code, positions an object (a refusal\'s sentence shown when it is refused)', [
        (int) $made['status'], ApiCall::errorTitle($made), $seriesId > 0, str_ends_with((string) ($made['headers']['location'] ?? ''), '/v1/alfa/documentseries/' . $seriesId),
        (string) ($attributes($made)['code'] ?? ''), $attributes($made)['positions'] ?? null,
    ], [201, '', true, true, 'S' . $run, []]);

    // The positions are read and written by the language's code, as the site names it (en-GB).
    $defaultCode = (string) (array_values(array_filter(
        array_keys(LanguageHelper::getLanguages('lang_code') ?: []),
        static fn (string $code): bool => MultilingualHelper::normaliseTag(tag: $code) === MultilingualHelper::normaliseTag(tag: $defaultTag),
    ))[0] ?? $defaultTag);
    $placed = $ask('PATCH', $seriesRoute, ['positions' => [$defaultCode => ['footer' => $run . ' footer']]]);
    $retitled = $ask('PATCH', $seriesRoute, ['title' => $run . ' series renamed']);
    check('[TP2] ★ a place\'s text written by language, kept by a PATCH that leaves positions out (a refusal\'s sentence shown)', [
        (int) $placed['status'], ApiCall::errorTitle($placed), (string) ($attributes($placed)['positions'][$defaultCode]['footer'] ?? ''),
        (int) $retitled['status'], ApiCall::errorTitle($retitled), (string) ($attributes($retitled)['title'] ?? ''), (string) ($attributes($retitled)['positions'][$defaultCode]['footer'] ?? ''),
    ], [200, '', $run . ' footer', 200, '', $run . ' series renamed', $run . ' footer']);

    $byType = $ask('GET', 'v1/alfa/documentseries?filter[doc_type]=' . rawurlencode(DocumentHelper::TYPE_RETAIL_RECEIPT) . '&filter[search]=S' . $run);
    $listedRow = ((array) ($byType['json']['data'] ?? []))[0]['attributes'] ?? [];
    check('[TP2] ★ listed by its type and its code, with its documents\' count; a sort the list does not offer refused', [
        (int) $byType['status'], $ids($byType), (int) ($listedRow['documents_count'] ?? -1), (int) $ask('GET', 'v1/alfa/documentseries?list[ordering]=nosuch')['status'],
    ], [200, [$seriesId], 0, 400]);

    $unpublished = $ask('PATCH', $seriesRoute, ['state' => 0]);
    $gone = $ask('DELETE', $seriesRoute);
    check('[TP2] ★ unpublished by PATCH; deleted: 204, gone (a refusal\'s sentence shown)', [
        (int) $unpublished['status'], ApiCall::errorTitle($unpublished), (int) ($attributes($unpublished)['state'] ?? -9), (int) $gone['status'], $count("SELECT COUNT(*) FROM `{$p}alfa_document_series` WHERE id = {$seriesId}"),
    ], [200, '', 0, 204, 0]);

    // [TP3] The Background screen's actions. A task of the run's own, as the work writes one; its run_after far ahead
    // unless it is staff's to wait.
    $task = static function (array $row) use ($db, &$owned): int {
        $object = (object) ($row + ['batch' => null, 'subject_type' => '', 'subject_id' => 0, 'scope_key' => null, 'weight' => 'light', 'priority' => 0,
            'rerun' => 0, 'payload' => '{}', 'history' => null, 'done_units' => 0, 'total_units' => 0, 'run_after' => '2999-01-01 00:00:00', 'claims' => 0,
            'failures' => 1, 'max_failures' => 6, 'last_error' => '', 'last_trigger' => '', 'origin' => 'cli', 'created_by' => 0, 'owner' => 'com_alfa',
            'cancel_requested' => 0, 'background' => 0, 'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        $db->insertObject('#__alfa_tasks', $object, 'id');
        $owned['tasks'][] = (int) $object->id;

        return (int) $object->id;
    };
    $stateOf = static fn (int $id): string => (string) $oracle->setQuery("SELECT state FROM `{$p}alfa_tasks` WHERE id = {$id}")->loadResult();
    $single = $task(['type' => Tasks::TYPE_SINGLE, 'handler' => 'suite.' . strtolower($run), 'state' => Tasks::STATE_FAILED]);
    $singleRoute = 'v1/alfa/tasks/' . $single;
    $resent = $ask('POST', $singleRoute . '/resend');
    $rerun = $ask('POST', $singleRoute . '/run-again');
    check('[TP3] ★ Resend and Run again of a single whose work offers neither: 409, kept failed', [
        (int) $resent['status'], ApiCall::errorTitle($resent) !== '', (int) $rerun['status'], $stateOf($single),
    ], [409, true, 409, Tasks::STATE_FAILED]);

    $unreasoned = $ask('POST', $singleRoute . '/resolve', ['reason' => '  ']);
    $resolved = $ask('POST', $singleRoute . '/resolve', ['reason' => $run . ' handled by hand', 'note' => 'x']);
    $again = $ask('POST', $singleRoute . '/resolve', ['reason' => $run . ' again']);
    check('[TP3] ★ Mark resolved: no reason 422 at /reason; with one 200 resolved, meta.message, the key it does not take a warning; again 409', [
        (int) $unreasoned['status'], $errors($unreasoned),
        (int) $resolved['status'], (string) ($attributes($resolved)['state'] ?? ''), (string) ($resolved['json']['meta']['message'] ?? '') !== '',
        array_column((array) ($resolved['json']['meta']['warnings'] ?? []), 'code'), (int) $again['status'],
    ], [422, ['422 /reason'], 200, Tasks::STATE_RESOLVED, true, ['not_a_field'], 409]);

    $scope = 'suite:' . strtolower($run);
    $owner = 'alfa-suite.' . strtolower($run);
    $job = $task(['type' => Tasks::TYPE_JOB, 'handler' => 'suite', 'owner' => $owner, 'scope_key' => $scope, 'state' => Tasks::STATE_FAILED]);
    $blocker = $task(['type' => Tasks::TYPE_JOB, 'handler' => 'suite', 'owner' => $owner, 'scope_key' => $scope, 'state' => Tasks::STATE_PENDING, 'failures' => 0]);
    $jobRoute = 'v1/alfa/tasks/' . $job;
    $blocked = $ask('POST', $jobRoute . '/retry');
    $keptWaiting = $ask('DELETE', 'v1/alfa/tasks/' . $blocker);
    $deletedSingle = $ask('DELETE', $singleRoute);
    check('[TP3] ★ the list\'s Delete: a finished entry 204, again 404; one still waiting 409, kept. Retry while another job of the same work waits: 409, kept failed', [
        (int) $deletedSingle['status'], (int) $ask('DELETE', $singleRoute)['status'], (int) $keptWaiting['status'], $stateOf($blocker),
        (int) $blocked['status'], $stateOf($job),
    ], [204, 404, 409, Tasks::STATE_PENDING, 409, Tasks::STATE_FAILED]);

    // Every tick paused while the job waits again, until the run puts the pause back.
    $owned['pause'] = ['before' => $db->setQuery("SELECT value FROM `{$p}alfa_meta` WHERE name = " . $db->quote(Runner::META_PAUSED))->loadResult()];
    $db->setQuery("REPLACE INTO `{$p}alfa_meta` (name, value) VALUES (" . $db->quote(Runner::META_PAUSED) . ", DATE_FORMAT(UTC_TIMESTAMP() + INTERVAL 2 MINUTE, '%Y-%m-%d %H:%i:%s'))")->execute();
    $db->setQuery("DELETE FROM `{$p}alfa_tasks` WHERE id = {$blocker}")->execute();
    $retried = $ask('POST', $jobRoute . '/retry');
    $uncancelled = $ask('POST', $jobRoute . '/cancel', ['reason' => '']);
    $cancelled = $ask('POST', $jobRoute . '/cancel', ['reason' => $run . ' started by mistake']);
    check('[TP3] ★ Retry: 200 back in the queue; Cancel: no reason 422 at /reason, with one 200 cancelled', [
        (int) $retried['status'], (string) ($attributes($retried)['state'] ?? ''), (string) ($retried['json']['meta']['message'] ?? '') !== '',
        (int) $uncancelled['status'], $errors($uncancelled), (int) $cancelled['status'], (string) ($attributes($cancelled)['state'] ?? ''), $stateOf($job),
    ], [200, Tasks::STATE_PENDING, true, 422, ['422 /reason'], 200, Tasks::STATE_CANCELLED, Tasks::STATE_CANCELLED]);

    // [TP4] Outgoing notifications: an extension's consumer of the run's own, a plugin that is not installed (the
    // runner's ticks stay paused, so nothing is handed to it), with three changes: one given up, one waiting out its
    // wait after a failed attempt, one sent.
    $consumerRow = (object) ['kind' => OutboundConsumers::KIND_PLUGIN, 'plugin' => 'alfa-suite.' . strtolower($run), 'name' => $run . ' extension',
        'topics' => OutboundTopics::ORDER_STATUS . ',' . OutboundTopics::ORDER_CREATED, 'state' => 1, 'created' => gmdate('Y-m-d H:i:s'), 'modified' => gmdate('Y-m-d H:i:s')];
    $db->insertObject(OutboundFeed::CONSUMERS, $consumerRow, 'id');
    $owned['consumers'][] = $consumer = (int) $consumerRow->id;
    $order = (int) $db->setQuery('SELECT COALESCE(MAX(id), 0) FROM ' . $db->quoteName('#__alfa_orders'))->loadResult() + 5001;
    $write = static function (string $topic, int $subject, string $state, string $extra) use ($db, $consumer): int {
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET consumer_id = ' . $consumer . ', topic = ' . $db->quote($topic) . ', subject_id = ' . $subject
            . ', unit_id = 0, payload = ' . $db->quote($topic === OutboundTopics::ORDER_STATUS ? '1:2' : '') . ', state = ' . $db->quote($state)
            . ', created = UTC_TIMESTAMP(6)' . $extra,
        )->execute();

        return (int) $db->insertid();
    };
    $given = $write(OutboundTopics::ORDER_STATUS, $order, OutboundDelivery::STATE_DEAD, ', attempts = 7, last_error = ' . $db->quote('suite: refused') . ', dead_at = UTC_TIMESTAMP(6)');
    $waiting = $write(OutboundTopics::ORDER_STATUS, $order + 1, OutboundDelivery::STATE_PENDING, ', attempts = 2, next_attempt_at = UTC_TIMESTAMP(6) + INTERVAL 1 HOUR, last_error = ' . $db->quote('suite: busy'));
    $sent = $write(OutboundTopics::ORDER_CREATED, $order + 2, OutboundDelivery::STATE_SENT, ', sent_at = UTC_TIMESTAMP(6), sent_json = ' . $db->quote('{"id":1,"topic":"order.created"}'));
    $deliveryRow = static fn (int $id): array => (array) ($oracle->setQuery('SELECT * FROM ' . $oracle->quoteName(OutboundFeed::DELIVERIES) . ' WHERE id = ' . $id)->loadAssoc() ?: []);
    $consumerRoute = 'v1/alfa/outbound/consumers/' . $consumer;
    $deliveriesRoute = 'v1/alfa/outbound/deliveries';

    $consumers = $ask('GET', 'v1/alfa/outbound/consumers');
    $listedConsumer = [];

    foreach ((array) ($consumers['json']['data'] ?? []) as $one) {
        if ((int) ($one['id'] ?? 0) === $consumer) {
            $listedConsumer = (array) ($one['attributes'] ?? []);
        }
    }

    $shown = static fn (array $attributes): array => array_intersect_key($attributes, array_flip(['kind', 'plugin', 'host', 'name', 'topics', 'state', 'waiting', 'dead']));
    $readConsumer = $ask('GET', $consumerRoute);
    check('[TP4] ★ the consumers as the card shows them: the run\'s extension, its plugin, topics, what waits and what was given up; one read; none 404', [
        (int) $consumers['status'], $shown($listedConsumer), (int) $readConsumer['status'], $shown($attributes($readConsumer)),
        (int) $ask('GET', 'v1/alfa/outbound/consumers/' . ($consumer + 100000))['status'],
    ], [200, $expectedConsumer = ['kind' => OutboundConsumers::KIND_PLUGIN, 'plugin' => 'alfa-suite.' . strtolower($run), 'host' => null, 'name' => $run . ' extension',
        'topics' => [OutboundTopics::ORDER_CREATED, OutboundTopics::ORDER_STATUS], 'state' => 1, 'waiting' => 1, 'dead' => 1], 200, $expectedConsumer, 404]);

    $byConsumer = $ask('GET', $deliveriesRoute . '?filter[consumer]=' . $consumer);
    $byKind = $ask('GET', $deliveriesRoute . '?filter[kind]=' . OutboundConsumers::KIND_PLUGIN . '&filter[search]=' . rawurlencode('#' . $given));
    $readDelivery = $ask('GET', $deliveriesRoute . '/' . $sent);
    check('[TP4] ★ the changes as the screen lists them (waiting first, then given up, then finished), by consumer and by kind; one read with its consumer; refusals 400', [
        (int) $byConsumer['status'], $ids($byConsumer), $ids($byKind),
        (int) $readDelivery['status'], (int) ($attributes($readDelivery)['consumer_id'] ?? 0), (string) ($attributes($readDelivery)['consumer_kind'] ?? ''),
        (string) ($attributes($readDelivery)['sent']['topic'] ?? ''),
        (int) $ask('GET', $deliveriesRoute . '?filter[kind]=fax')['status'], (int) $ask('GET', $deliveriesRoute . '?filter[consumer]=0')['status'],
        (int) $ask('GET', $deliveriesRoute . '?list[ordering]=topic')['status'], (int) $ask('GET', $deliveriesRoute . '/' . ($sent + 100000))['status'],
    ], [200, [$waiting, $given, $sent], [$given], 200, $consumer, OutboundConsumers::KIND_PLUGIN, OutboundTopics::ORDER_CREATED, 400, 400, 400, 404]);

    $back = $ask('POST', $deliveriesRoute . '/' . $given . '/retry');
    $notWaiting = $ask('POST', $deliveriesRoute . '/' . $sent . '/retry');
    check('[TP4] ★ Try again now: the change given up back in the queue, its attempts reset; on the sent one 409, kept', [
        (int) $back['status'], (string) ($back['json']['meta']['outcome']['code'] ?? ''), (string) ($deliveryRow($given)['state'] ?? ''), (int) ($deliveryRow($given)['attempts'] ?? -1),
        (int) $notWaiting['status'], ApiCall::errorTitle($notWaiting) !== '', (string) ($deliveryRow($sent)['state'] ?? ''),
    ], [200, OutboundConsumers::ROW_BACK, OutboundDelivery::STATE_PENDING, 0, 409, true, OutboundDelivery::STATE_SENT]);

    $giveUp = static fn () => $db->setQuery('UPDATE ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET state = ' . $db->quote(OutboundDelivery::STATE_DEAD)
        . ', pending = NULL, dead_at = UTC_TIMESTAMP(6) WHERE id = ' . $given)->execute();
    $giveUp();
    $retried = $ask('POST', $consumerRoute . '/retry');
    $giveUp();
    $discarded = $ask('POST', $consumerRoute . '/discard');
    check('[TP4] ★ the card\'s Retry and Discard: the consumer with meta.retry (one back) and meta.discard (one discarded)', [
        (int) $retried['status'], (int) ($retried['json']['meta']['retry']['back'] ?? -1), $retried['json']['meta']['retry']['more'] ?? null,
        (int) $discarded['status'], (int) ($discarded['json']['meta']['discard']['discarded'] ?? -1), (string) ($deliveryRow($given)['state'] ?? ''),
        (int) ($attributes($discarded)['dead'] ?? -1),
    ], [200, 1, false, 200, 1, OutboundDelivery::STATE_DISCARDED, 0]);

    $paused = $ask('POST', $consumerRoute . '/pause');
    $pausedState = $count('SELECT state FROM ' . $oracle->quoteName(OutboundFeed::CONSUMERS) . ' WHERE id = ' . $consumer);
    $resumed = $ask('POST', $consumerRoute . '/resume');
    check('[TP4] ★ Pause and Resume: the consumer with the screen\'s sentence; none 404', [
        (int) $paused['status'], (int) ($attributes($paused)['state'] ?? -1), $pausedState, (string) ($paused['json']['meta']['message'] ?? '') !== '',
        (int) $resumed['status'], (int) ($attributes($resumed)['state'] ?? -1),
        (int) $ask('POST', 'v1/alfa/outbound/consumers/' . ($consumer + 100000) . '/pause')['status'],
    ], [200, 0, 0, true, 200, 1, 404]);

    $keptWaiting = $ask('DELETE', $deliveriesRoute . '/' . $waiting);
    $deletedSent = $ask('DELETE', $deliveriesRoute . '/' . $sent);
    check('[TP4] ★ Delete: a change waiting 409 and kept; the sent one 204 and gone, again 404', [
        (int) $keptWaiting['status'], $deliveryRow($waiting) !== [], (int) $deletedSent['status'], $deliveryRow($sent), (int) $ask('DELETE', $deliveriesRoute . '/' . $sent)['status'],
    ], [409, true, 204, [], 404]);

    $listedRoutes = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if (str_starts_with($entry['route']->getPattern(), 'v1/alfa/outbound')) {
            $listedRoutes[implode(',', $entry['route']->getMethods()) . ' ' . $entry['route']->getPattern()] = $entry['access']?->permissions;
        }
    }

    ksort($listedRoutes);
    $tools = ['alfa.tools'];
    check('[TP4] ★ the API routes page lists every Outgoing notifications route with Use Maintenance Tools', $listedRoutes, [
        'DELETE v1/alfa/outbound/deliveries/:id' => $tools,
        'GET v1/alfa/outbound/consumers' => $tools,
        'GET v1/alfa/outbound/consumers/:id' => $tools,
        'GET v1/alfa/outbound/deliveries' => $tools,
        'GET v1/alfa/outbound/deliveries/:id' => $tools,
        'POST v1/alfa/outbound/consumers/:id/discard' => $tools,
        'POST v1/alfa/outbound/consumers/:id/pause' => $tools,
        'POST v1/alfa/outbound/consumers/:id/resume' => $tools,
        'POST v1/alfa/outbound/consumers/:id/retry' => $tools,
        'POST v1/alfa/outbound/deliveries/:id/retry' => $tools,
    ]);

    // [TP5] The tools: core's, as the Tools screen and the Background toolbar list them.
    $toolsList = $ask('GET', 'v1/alfa/tools');
    $card = static function (string $action) use ($toolsList): array {
        foreach ((array) ($toolsList['json']['data'] ?? []) as $one) {
            if ((string) ($one['id'] ?? '') === 'core/com_alfa:' . $action) {
                return (array) ($one['attributes'] ?? []);
            }
        }

        return [];
    };
    $runs = static fn (array $attributes): array => array_intersect_key($attributes, array_flip(['action', 'owner', 'surface', 'runs', 'mutates', 'enabled']));
    check('[TP5] ★ the tools as their cards show them: the price index check reads only, Delete finished tasks a chunked tool that changes the shop, the price check a page of its own', [
        (int) $toolsList['status'], $runs($card('pricing.check')), (string) ($card('pricing.check')['title'] ?? '') !== '',
        $runs($card('tasks.prune')), (string) ($card('pricing.audit')['runs'] ?? ''),
    ], [200, ['action' => 'pricing.check', 'owner' => 'core/com_alfa', 'surface' => 'maintenance', 'runs' => 'single', 'mutates' => false, 'enabled' => true], true,
        ['action' => 'tasks.prune', 'owner' => 'core/com_alfa', 'surface' => 'background', 'runs' => 'chunked', 'mutates' => true, 'enabled' => true], 'page']);

    $checked = $ask('POST', 'v1/alfa/tools/run', ['action' => 'pricing.check']);
    check('[TP5] ★ the price index check run with no key (it reads only): its sentence', [
        (int) $checked['status'], ApiCall::errorTitle($checked), (string) ($checked['json']['data']['id'] ?? ''), (string) ($attributes($checked)['message'] ?? '') !== '',
        $attributes($checked)['refresh'] ?? null,
    ], [200, '', 'core/com_alfa:pricing.check', true, false]);

    $key = static function (string $what) use (&$owned, $run): string {
        return $owned['once'][] = $run . '-tool-' . $what;
    };
    check('[TP5] ★ refused at their pointers: no action, a tool no one lists, a page, an owner that does not list it, no key, no place to start', [
        $errors($ask('POST', 'v1/alfa/tools/run', [])),
        $errors($ask('POST', 'v1/alfa/tools/run', ['action' => 'nosuch.' . strtolower($run)])),
        $errors($ask('POST', 'v1/alfa/tools/run', ['action' => 'pricing.audit'])),
        $errors($ask('POST', 'v1/alfa/tools/run', ['action' => 'pricing.check', 'owner' => 'alfa/nosuch' . strtolower($run)])),
        $errors($ask('POST', 'v1/alfa/tools/plan', ['action' => 'tasks.prune'])),
        $errors($ask('POST', 'v1/alfa/tools/chunk', ['action' => 'tasks.prune', 'once' => $key('offset'), 'offset' => -1])),
    ], [['422 /action'], ['422 /action'], ['422 /action'], ['422 /owner'], ['422 /once'], ['422 /offset']]);

    $planKey = $key('plan');
    $planned = $ask('POST', 'v1/alfa/tools/plan', ['action' => 'tasks.prune', 'once' => $planKey]);
    $replayed = $ask('POST', 'v1/alfa/tools/plan', ['action' => 'tasks.prune', 'once' => $planKey]);
    $steps = [];
    $offset = 0;

    for ($step = 1; $step <= 50; $step++) {
        $steps[] = $answer = $ask('POST', 'v1/alfa/tools/chunk', ['action' => 'tasks.prune', 'once' => $key('step' . $step), 'offset' => $offset]);

        if ((int) $answer['status'] !== 200 || ($attributes($answer)['done'] ?? true) === true) {
            break;
        }

        $offset = (int) ($attributes($answer)['next'] ?? 0);
    }

    $last = $steps[array_key_last($steps)];
    check('[TP5] ★ Delete finished tasks: planned (its total, no job), the same key again 409 at /once, stepped to its end with a fresh key each step', [
        (int) $planned['status'], (int) ($attributes($planned)['total'] ?? 0) >= 1, \array_key_exists('job', $attributes($planned)) ? $attributes($planned)['job'] : 'absent',
        (int) $replayed['status'], $errors($replayed),
        array_values(array_unique(array_map(static fn (array $one): int => (int) $one['status'], $steps))), $attributes($last)['done'] ?? null,
        (string) ($attributes($last)['message'] ?? '') !== '',
    ], [200, true, null, 409, ['409 /once'], [200], true, true]);

    // The gallery's missing thumbnails: the job it queues waits (every tick is paused) and is deleted with the run's
    // tasks; one already waiting or running is joined, and kept.
    $remember(ThumbnailRecreation::META);
    $activeThumbnails = $count("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_tasks` WHERE scope_key = " . $db->quote(ThumbnailsRecreateJob::NAME)
        . ' AND state IN (' . $db->quote(Tasks::STATE_PENDING) . ', ' . $db->quote(Tasks::STATE_RUNNING) . ')');
    $queued = $ask('POST', 'v1/alfa/tools/plan', ['action' => 'media.thumbnails.missing', 'once' => $key('thumbnails')]);
    $thumbnailsJob = (int) ($attributes($queued)['job'] ?? 0);

    if ($activeThumbnails === 0 && $thumbnailsJob > 0) {
        $owned['tasks'][] = $thumbnailsJob;
    }

    check('[TP5] ★ a tool that queues a job: 202 with the job, Location the task\'s full address as a record\'s is (one already waiting joined)', [
        (int) $queued['status'], ApiCall::errorTitle($queued), $thumbnailsJob > 0, str_starts_with($addressRoot, 'http'),
        (string) ($queued['headers']['location'] ?? '') === $addressRoot . 'v1/alfa/tasks/' . $thumbnailsJob,
        $activeThumbnails === 0 || $thumbnailsJob === $activeThumbnails,
    ], [202, '', true, true, true, true]);

    $listedTools = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if (str_starts_with($entry['route']->getPattern(), 'v1/alfa/tools')) {
            $listedTools[implode(',', $entry['route']->getMethods()) . ' ' . $entry['route']->getPattern()] = $entry['access']?->permissions;
        }
    }

    ksort($listedTools);
    check('[TP5] ★ the API routes page lists every tools route with Use Maintenance Tools', $listedTools, [
        'GET v1/alfa/tools' => $tools,
        'POST v1/alfa/tools/chunk' => $tools,
        'POST v1/alfa/tools/plan' => $tools,
        'POST v1/alfa/tools/run' => $tools,
    ]);

    // [TP6] The price check, as its page reads it; its run asked for waits (every tick is paused) and is deleted with
    // the run's tasks, one already waiting or running joined and kept.
    $standing = $ask('GET', 'v1/alfa/priceaudit');
    $standingState = (string) ($attributes($standing)['state'] ?? '');
    $sectionsShown = \is_array($attributes($standing)['sections'] ?? null) ? array_keys($attributes($standing)['sections']) : [];
    $findings = $ask('GET', 'v1/alfa/priceaudit/findings?filter[section]=' . PriceAudit::SECTION_UNPRICED . '&page[limit]=5');
    $findingIds = array_map(static fn (array $one): string => (string) ($one['id'] ?? ''), (array) ($findings['json']['data'] ?? []));
    check('[TP6] ★ the price check as its page reads it; a section\'s findings a page at a time; a section it does not have 400', [
        (int) $standing['status'], \in_array($standingState, [PriceAuditStore::STATE_NEVER, PriceAuditStore::STATE_RUNNING, PriceAuditStore::STATE_COMPLETE, PriceAuditStore::STATE_STALE, PriceAuditStore::STATE_FAILED], true),
        array_diff($sectionsShown, PriceAudit::SECTIONS), (int) $findings['status'], \is_int($findings['json']['meta']['total'] ?? null), \count($findingIds) <= 5,
        array_values(array_filter($findingIds, static fn (string $id): bool => !str_starts_with($id, PriceAudit::SECTION_UNPRICED . ':'))),
        (int) $ask('GET', 'v1/alfa/priceaudit/findings?filter[section]=prices')['status'], (int) $ask('GET', 'v1/alfa/priceaudit/findings')['status'],
    ], [200, true, [], 200, true, true, [], 400, 400]);

    $activeCheck = $count("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_tasks` WHERE handler = " . $db->quote(PriceAuditJob::NAME)
        . ' AND state IN (' . $db->quote(Tasks::STATE_PENDING) . ', ' . $db->quote(Tasks::STATE_RUNNING) . ')');
    $rechecked = $ask('POST', 'v1/alfa/priceaudit/recheck');
    $checkJob = (int) ($attributes($rechecked)['job']['id'] ?? 0);

    if ($activeCheck === 0 && $checkJob > 0) {
        $owned['tasks'][] = $checkJob;
    }

    check('[TP6] ★ Check again: 202 with the run due now, Location its task, the page\'s sentence (one already waiting joined)', [
        (int) $rechecked['status'], ApiCall::errorTitle($rechecked), $checkJob > 0, (string) ($attributes($rechecked)['state'] ?? ''),
        str_ends_with((string) ($rechecked['headers']['location'] ?? ''), 'v1/alfa/tasks/' . $checkJob), (string) ($rechecked['json']['meta']['message'] ?? '') !== '',
        $activeCheck === 0 || $checkJob === $activeCheck,
    ], [202, '', true, PriceAuditStore::STATE_RUNNING, true, true, true]);

    $listedCheck = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if (str_starts_with($entry['route']->getPattern(), 'v1/alfa/priceaudit')) {
            $listedCheck[implode(',', $entry['route']->getMethods()) . ' ' . $entry['route']->getPattern()] = $entry['access']?->permissions;
        }
    }

    ksort($listedCheck);
    check('[TP6] ★ the API routes page lists every price check route with Super User', $listedCheck, [
        'GET v1/alfa/priceaudit' => ['core.admin'],
        'GET v1/alfa/priceaudit/findings' => ['core.admin'],
        'POST v1/alfa/priceaudit/recheck' => ['core.admin'],
    ]);

    // [TP7] Tools > Media: rows and a file of the run's own, in a folder of its own inside the upload folder.
    $uploadRoot = rtrim(MediaHelper::getUploadRoot(), '/');
    $folder = 'suite-' . strtolower($run);
    $relative = ltrim(substr($uploadRoot, \strlen(rtrim(JPATH_ROOT, '/'))), '/') . '/' . $folder;
    $ghost = $count("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_items`") + 100000;
    $live = $count("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_items`");
    $mediaRow = static function (int $itemId, string $name) use ($db, $relative, &$owned): int {
        $row = (object) ['item_id' => $itemId, 'type' => 'image', 'path' => $relative . '/' . $name, 'thumbnail' => '', 'alt' => '', 'ordering' => 0, 'origin' => 'item'];
        $db->insertObject('#__alfa_media', $row, 'id');

        return $owned['media'][] = (int) $row->id;
    };
    $orphanOne = $mediaRow($ghost, 'gone-one.webp');
    $orphanTwo = $mediaRow($ghost, 'gone-two.webp');
    $missingOne = $live > 0 ? $mediaRow($live, 'gone-three.webp') : 0;
    $owned['files'][] = $uploadRoot . '/' . $folder;
    mkdir($uploadRoot . '/' . $folder, 0755, true);
    $owned['files'][] = $uploadRoot . '/' . $folder . '/stray.txt';
    file_put_contents($uploadRoot . '/' . $folder . '/stray.txt', 'suite');
    $search = '&filter[search]=' . rawurlencode($folder);
    $mediaIds = static fn (array $answer): array => array_map(static fn (array $one): int => (int) ($one['id'] ?? 0), (array) ($answer['json']['data'] ?? []));
    $orphans = $ask('GET', 'v1/alfa/media?filter[status]=orphan' . $search . '&list[ordering]=id&list[direction]=asc');
    $missing = $ask('GET', 'v1/alfa/media?filter[status]=missing' . $search . '&list[ordering]=id&list[direction]=asc');
    $firstOrphan = (array) ($orphans['json']['data'][0]['attributes'] ?? []);
    $untracked = $ask('GET', 'v1/alfa/media/untracked?filter[search]=' . rawurlencode($folder));
    check('[TP7] ★ the rows by status and the untracked files as the screen lists them; a status or a sort it does not offer 400', [
        (int) $orphans['status'], $mediaIds($orphans), $firstOrphan['is_orphan'] ?? null, $firstOrphan['file_missing'] ?? null, (int) ($orphans['json']['meta']['total'] ?? -1),
        $mediaIds($missing), (int) $untracked['status'], array_map(static fn (array $one): string => (string) ($one['id'] ?? ''), (array) ($untracked['json']['data'] ?? [])),
        (int) ($untracked['json']['data'][0]['attributes']['size'] ?? -1),
        (int) $ask('GET', 'v1/alfa/media?filter[status]=gone')['status'], (int) $ask('GET', 'v1/alfa/media?list[ordering]=size')['status'],
    ], [200, [$orphanOne, $orphanTwo], true, true, 2, array_values(array_filter([$orphanOne, $orphanTwo, $missingOne])), 200, [$relative . '/stray.txt'], 5, 400, 400]);

    $deletedRow = $ask('DELETE', 'v1/alfa/media/' . $orphanOne);
    $noPaths = $ask('POST', 'v1/alfa/media/untracked/delete', ['paths' => []]);
    $deletedFile = $ask('POST', 'v1/alfa/media/untracked/delete', ['paths' => [$relative . '/stray.txt']]);
    check('[TP7] ★ Delete of one row 204, again 404; the untracked file deleted by its path, no paths 422 at /paths', [
        (int) $deletedRow['status'], $count("SELECT COUNT(*) FROM `{$p}alfa_media` WHERE id = {$orphanOne}"), (int) $ask('DELETE', 'v1/alfa/media/' . $orphanOne)['status'],
        $errors($noPaths), (int) $deletedFile['status'], (int) ($deletedFile['json']['meta']['deleted'] ?? -1), is_file($uploadRoot . '/' . $folder . '/stray.txt'),
        $errors($ask('POST', 'v1/alfa/media/clean', ['kind' => 'everything'])),
    ], [204, 0, 404, ['422 /paths'], 200, 1, false, ['422 /kind']]);

    // Delete all runs on every leftover of its kind in the shop: run only when the run's own rows are the only ones.
    $ownOrphans = array_values(array_diff(MediaHelper::findOrphanMediaIds(), [$orphanTwo]));

    if ($ownOrphans === []) {
        $cleanedOrphans = $ask('POST', 'v1/alfa/media/clean', ['kind' => 'orphan']);
        check('[TP7] ★ Delete all orphans: the run\'s orphan row gone, meta.deleted and the screen\'s sentence', [
            (int) $cleanedOrphans['status'], (int) ($cleanedOrphans['json']['meta']['deleted'] ?? -1), (string) ($cleanedOrphans['json']['meta']['message'] ?? '') !== '',
            $count("SELECT COUNT(*) FROM `{$p}alfa_media` WHERE id = {$orphanTwo}"),
        ], [200, 1, true, 0]);
    } else {
        echo '  note [TP7] Delete all orphans not run: the shop holds ' . \count($ownOrphans) . " orphan media rows of its own, which it would delete\n";
    }

    $ownMissing = array_values(array_diff(MediaHelper::findMissingFileMediaIds(), [$orphanTwo, $missingOne]));

    if ($missingOne > 0 && $ownMissing === []) {
        $cleanedMissing = $ask('POST', 'v1/alfa/media/clean', ['kind' => 'missing']);
        check('[TP7] ★ Delete all rows whose file is missing: the run\'s rows gone, meta.deleted', [
            (int) $cleanedMissing['status'], (int) ($cleanedMissing['json']['meta']['deleted'] ?? -1) >= 1,
            $count("SELECT COUNT(*) FROM `{$p}alfa_media` WHERE id = {$missingOne}"),
        ], [200, true, 0]);
    } else {
        echo '  note [TP7] Delete all rows whose file is missing not run: the shop holds ' . \count($ownMissing) . " such rows of its own, which it would delete\n";
    }

    $listedMedia = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if (str_starts_with($entry['route']->getPattern(), 'v1/alfa/media')) {
            $listedMedia[implode(',', $entry['route']->getMethods()) . ' ' . $entry['route']->getPattern()] = $entry['access']?->permissions;
        }
    }

    ksort($listedMedia);
    check('[TP7] ★ the API routes page lists every media route with Use Maintenance Tools', $listedMedia, [
        'DELETE v1/alfa/media/:id' => $tools,
        'GET v1/alfa/media' => $tools,
        'GET v1/alfa/media/untracked' => $tools,
        'POST v1/alfa/media/clean' => $tools,
        'POST v1/alfa/media/untracked/delete' => $tools,
    ]);

    // [TP8] The Dashboard, as it reads for the run's user; the runs its buttons ask for wait (every tick is paused).
    $board = $ask('GET', 'v1/alfa/dashboard');
    $checkKeys = array_map(static fn (array $one): string => (string) ($one['key'] ?? ''), (array) ($attributes($board)['checks'] ?? []));
    check('[TP8] ★ the Dashboard as it reads: its figures, its checks (the figures first, the price check among them), its tiles', [
        (int) $board['status'], \array_key_exists('figures', $attributes($board)), $checkKeys[0] ?? '', \in_array(PriceAuditStore::key(), $checkKeys, true),
        \is_array($attributes($board)['tiles'] ?? null),
    ], [200, true, DashboardFiguresStore::key(), true, true]);

    $tileRoute = 'v1/alfa/dashboard/tiles/' . CoreCardProvider::ID . ':';
    $tileChecked = $ask('POST', $tileRoute . 'prices/recheck');
    check('[TP8] ★ Check again on the price check\'s tile: 202 joining the run TP6 asked for, Location its task, the Dashboard\'s sentence; a tile not seen 404', [
        (int) $tileChecked['status'], ApiCall::errorTitle($tileChecked), (string) ($attributes($tileChecked)['key'] ?? ''), (int) ($attributes($tileChecked)['job']['id'] ?? 0) === $checkJob,
        str_ends_with((string) ($tileChecked['headers']['location'] ?? ''), 'v1/alfa/tasks/' . $checkJob), (string) ($tileChecked['json']['meta']['message'] ?? '') !== '',
        (int) $ask('POST', $tileRoute . 'nosuch/recheck')['status'],
    ], [202, '', PriceAuditStore::key(), true, true, true, 404]);

    $remember(DashboardFiguresStore::key() . '.update');
    $taskCeiling = $count("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_tasks`");
    $updated = $ask('POST', 'v1/alfa/dashboard/update');

    foreach ((array) ($updated['json']['meta']['update']['jobs'] ?? []) as $job) {
        if ((int) $job > $taskCeiling) {
            $owned['tasks'][] = (int) $job;
        }
    }

    check('[TP8] ★ Update all: 202, every check the Dashboard reads asked for, none failed, the Dashboard\'s sentence', [
        (int) $updated['status'], ApiCall::errorTitle($updated), (int) ($updated['json']['meta']['update']['queued'] ?? -1), (int) ($updated['json']['meta']['update']['failed'] ?? -1),
        (string) ($updated['json']['meta']['message'] ?? '') !== '',
    ], [202, '', \count($checkKeys), 0, true]);

    $listedBoard = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if (str_starts_with($entry['route']->getPattern(), 'v1/alfa/dashboard')) {
            $listedBoard[implode(',', $entry['route']->getMethods()) . ' ' . $entry['route']->getPattern()] = $entry['access']?->permissions;
        }
    }

    ksort($listedBoard);
    check('[TP8] ★ the API routes page lists every Dashboard route, asking nothing beyond the API\'s sign-in', $listedBoard, [
        'GET v1/alfa/dashboard' => [],
        'POST v1/alfa/dashboard/tiles/:tile/recheck' => [],
        'POST v1/alfa/dashboard/update' => [],
    ]);

    // [TP10] Tools > Extensions. Its actions are asked only of Alfa Commerce itself, which the screen does not list, so
    // nothing is cleared or removed; Try loading again only of a row no failed load marks, which it leaves as it is.
    $listing = $ask('GET', 'v1/alfa/extensions');
    $listed = (array) ($listing['json']['data'] ?? []);
    $supports = ['supported', 'unsupported', 'failed', 'unread', 'remove_only', 'busy'];
    check('[TP10] ★ listed as the screen lists them: its rows, each with what Clear Data can do with it, and meta (busy, may clear, may remove, the words a clear asks)', [
        (int) $listing['status'], ApiCall::errorTitle($listing), $ids($listing),
        array_values(array_filter($listed, static fn (array $row): bool => !\in_array($row['attributes']['support']['status'] ?? null, $supports, true))),
        $listing['json']['meta']['may_clear'] ?? null, $listing['json']['meta']['may_remove'] ?? null, $listing['json']['meta']['phrase'] ?? null,
    ], [200, '', array_map(static fn (array $row): int => (int) $row['extension_id'], (new ClearDataExtensions())->rows()), [], true, true, ClearDataExtensions::PHRASE]);

    $alfaId = $count("SELECT extension_id FROM `{$p}extensions` WHERE type = 'component' AND element = 'com_alfa'");
    $pointers = static fn (array $answer): array => array_map(static fn (array $error): string => (string) ($error['source']['pointer'] ?? ''), (array) ($answer['json']['errors'] ?? []));
    $outcomes = static fn (array $answer): array => array_map(static fn (array $row): string => (string) ($row['attributes']['status'] ?? ''), (array) ($answer['json']['data'] ?? []));
    $nothing = $ask('POST', 'v1/alfa/extensions/clear', []);
    $wrongWords = $ask('POST', 'v1/alfa/extensions/clear', ['ids' => [$alfaId], 'phrase' => 'delete']);
    $cleared = $ask('POST', 'v1/alfa/extensions/clear', ['ids' => [$alfaId], 'phrase' => ClearDataExtensions::PHRASE]);
    $removed = $ask('POST', 'v1/alfa/extensions/remove', ['ids' => [$alfaId]]);
    $removedWithData = $ask('POST', 'v1/alfa/extensions/remove-data', ['ids' => [$alfaId], 'phrase' => ClearDataExtensions::PHRASE, 'force' => 1]);
    check('[TP10] ★ Clear Data with no ids nor words 422 at /ids and /phrase, with the wrong words 422 at /phrase (the screen\'s sentence); of Alfa Commerce itself, Clear Data, Remove extension only and Remove extension and its data each answer it refused, the screen\'s sentence, a key the body does not take a warning; it stays installed', [
        (int) $nothing['status'], $pointers($nothing), (int) $wrongWords['status'], $pointers($wrongWords),
        ApiCall::errorTitle($wrongWords) === 'phrase: ' . ClearDataExtensions::phraseRefusal(),
        (int) $cleared['status'], $outcomes($cleared), (int) $removed['status'], $outcomes($removed), (int) $removedWithData['status'], $outcomes($removedWithData),
        (string) ($removed['json']['data'][0]['attributes']['message'] ?? '') === Text::sprintf('COM_ALFA_EXTENSIONS_REFUSED_NOT_LISTED', $alfaId),
        array_column((array) ($removedWithData['json']['meta']['warnings'] ?? []), 'pointer'),
        $count("SELECT COUNT(*) FROM `{$p}extensions` WHERE extension_id = {$alfaId}"),
    ], [422, ['/ids', '/phrase'], 422, ['/phrase'], true, 200, ['refused'], 200, ['refused'], 200, ['refused'], true, ['/force'], 1]);

    // Try loading again: of a row neither it nor one of its extensions failed to load (no mark to take away).
    $untouched = array_values(array_filter($listed, static function (array $row): bool {
        $marked = static fn (array $entry): bool => (bool) ($entry['support']['stale'] ?? false) || \in_array($entry['support']['status'] ?? '', ['failed', 'unread', 'busy'], true);

        return !$marked($row['attributes']) && array_filter((array) ($row['attributes']['children'] ?? []), $marked) === [];
    }))[0]['attributes'] ?? null;
    $notListedLoad = $ask('POST', 'v1/alfa/extensions/' . $alfaId . '/retry-load');

    if ($untouched === null) {
        echo "  note [TP10] the shop lists no extension that loaded cleanly: Try loading again is checked only on one the screen does not list\n";
        check('[TP10] ★ Try loading again of one the screen does not list 404', (int) $notListedLoad['status'], 404);
    } else {
        $reloaded = $ask('POST', 'v1/alfa/extensions/' . (int) $untouched['id'] . '/retry-load');
        check('[TP10] ★ Try loading again: 200 naming the extension with the screen\'s sentence; of one the screen does not list 404', [
            (int) $reloaded['status'], ApiCall::errorTitle($reloaded), (string) ($attributes($reloaded)['name'] ?? ''), (string) ($reloaded['json']['meta']['message'] ?? '') !== '',
            (int) $notListedLoad['status'],
        ], [200, '', (string) $untouched['name'], true, 404]);
    }

    $listedExtensions = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if (str_starts_with($entry['route']->getPattern(), 'v1/alfa/extensions')) {
            $listedExtensions[implode(',', $entry['route']->getMethods()) . ' ' . $entry['route']->getPattern()] = [$entry['route']->getController(), $entry['access']?->permissions];
        }
    }

    ksort($listedExtensions);
    check('[TP10] ★ the API routes page lists every Tools > Extensions route, each running its task and asking Use Maintenance Tools', $listedExtensions, [
        'GET v1/alfa/extensions' => ['extensions.displayList', $tools],
        'POST v1/alfa/extensions/:id/retry-load' => ['extensions.retryLoad', $tools],
        'POST v1/alfa/extensions/clear' => ['extensions.clear', $tools],
        'POST v1/alfa/extensions/remove' => ['extensions.remove', $tools],
        'POST v1/alfa/extensions/remove-data' => ['extensions.removeData', $tools],
    ]);

    // [TP11] The stock check. Its actions are asked of a product, an order line and an order that do not exist, and
    // with values missing, so each is refused before anything is written; the run Check again asks for waits (every
    // tick is paused) and is deleted with the run's tasks, one already waiting or running joined and kept.
    $stockSections = StockAuditStore::sections();
    $stock = $ask('GET', 'v1/alfa/inventoryaudit');
    $stockShown = \is_array($attributes($stock)['sections'] ?? null) ? array_keys($attributes($stock)['sections']) : [];
    $stockFindings = $ask('GET', 'v1/alfa/inventoryaudit/findings?filter[section]=' . $stockSections[0] . '&page[limit]=5');
    $stockFindingIds = array_map(static fn (array $one): string => (string) ($one['id'] ?? ''), (array) ($stockFindings['json']['data'] ?? []));
    check('[TP11] ★ the stock check as its page reads it; a section\'s findings a page at a time; a section it does not have 400', [
        (int) $stock['status'], (string) ($attributes($stock)['id'] ?? ''),
        \in_array((string) ($attributes($stock)['state'] ?? ''), [StockAuditStore::STATE_NEVER, StockAuditStore::STATE_RUNNING, StockAuditStore::STATE_COMPLETE, StockAuditStore::STATE_STALE, StockAuditStore::STATE_FAILED], true),
        array_values(array_diff($stockShown, $stockSections)), (int) $stockFindings['status'], \is_int($stockFindings['json']['meta']['total'] ?? null), \count($stockFindingIds) <= 5,
        array_values(array_filter($stockFindingIds, static fn (string $id): bool => !str_starts_with($id, $stockSections[0] . ':'))),
        (int) $ask('GET', 'v1/alfa/inventoryaudit/findings?filter[section]=nosuch')['status'],
    ], [200, StockAuditStore::key(), true, [], 200, true, true, [], 400]);

    $activeStock = $count("SELECT COALESCE(MAX(id), 0) FROM `{$p}alfa_tasks` WHERE handler = " . $db->quote(StockAuditStore::handler())
        . ' AND state IN (' . $db->quote(Tasks::STATE_PENDING) . ', ' . $db->quote(Tasks::STATE_RUNNING) . ')');
    $stockRechecked = $ask('POST', 'v1/alfa/inventoryaudit/recheck');
    $stockJob = (int) ($attributes($stockRechecked)['job']['id'] ?? 0);

    if ($activeStock === 0 && $stockJob > 0) {
        $owned['tasks'][] = $stockJob;
    }

    check('[TP11] ★ Check again: 202 with the run due now, Location its task, the page\'s sentence (one already waiting joined)', [
        (int) $stockRechecked['status'], ApiCall::errorTitle($stockRechecked), $stockJob > 0, (string) ($attributes($stockRechecked)['state'] ?? ''),
        str_ends_with((string) ($stockRechecked['headers']['location'] ?? ''), 'v1/alfa/tasks/' . $stockJob), (string) ($stockRechecked['json']['meta']['message'] ?? '') !== '',
        $activeStock === 0 || $stockJob === $activeStock,
    ], [202, '', true, StockAuditStore::STATE_RUNNING, true, true, true]);

    $noItem = $count("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_items`");
    $noLine = $count("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_order_items`");
    $noOrder = $count("SELECT COALESCE(MAX(id), 0) + 1000 FROM `{$p}alfa_orders`");
    $refusedAt = static fn (array $answer): array => [(int) $answer['status'], $pointers($answer)];
    $repairedGone = $ask('POST', 'v1/alfa/inventoryaudit/repair', ['item_id' => $noItem]);
    $stoppedRun = $ask('POST', 'v1/alfa/inventoryaudit/repair-all', ['item_ids' => [$noItem]]);
    check('[TP11] ★ Repair figures: of a product that does not exist 422 at /item_id (the page\'s words), no id 422 at /item_id; Repair all with neither a section nor products 422, a section the check does not have 422 at /section, no products 422 at /item_ids, of a product that does not exist stopped at it with nothing repaired', [
        $refusedAt($repairedGone), str_starts_with(ApiCall::errorTitle($repairedGone), 'item_id: ' . Text::_('COM_ALFA_INVENTORY_AUDIT_REASON_ITEM_GONE')),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/repair', ['item_id' => 'twelve'])),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/repair-all', [])),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/repair-all', ['section' => 'nosuch'])),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/repair-all', ['item_ids' => []])),
        (int) $stoppedRun['status'], ApiCall::errorTitle($stoppedRun),
        [$attributes($stoppedRun)['stopped'] ?? null, $attributes($stoppedRun)['stopped_at'] ?? null, $attributes($stoppedRun)['repaired'] ?? null, \array_key_exists('job', $attributes($stoppedRun)) ? $attributes($stoppedRun)['job'] : 'absent'],
        (string) ($stoppedRun['json']['meta']['message'] ?? '') !== '',
    ], [[422, ['/item_id']], true, [422, ['/item_id']], [422, ['']], [422, ['/section']], [422, ['/item_ids']], 200, '', [true, $noItem, 0, null], true]);

    $longReason = str_repeat('x', InventoryAuditActions::REASON_MAX + 1);
    check('[TP11] ★ Write off, Resolve an order line and Serve an order first refused before anything is written: no reason or a reason too long 422 at /reason; a product, a line that does not exist 422 at /item_id, /line_id; no action 422 at /action; an order with no open reservation 409', [
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/write-off', ['item_id' => $noItem])),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/write-off', ['item_id' => $noItem, 'reason' => $longReason])),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/write-off', ['item_id' => $noItem, 'combination_id' => 0, 'reason' => $run])),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/resolve-line', ['line_id' => $noLine, 'reason' => $run])),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/resolve-line', ['line_id' => $noLine, 'action' => InventoryService::RESOLVE_HISTORICAL_PARENT, 'reason' => ''])),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/resolve-line', ['line_id' => $noLine, 'action' => InventoryService::RESOLVE_HISTORICAL_PARENT, 'reason' => $run])),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/serve-first', ['order_id' => $noOrder, 'reason' => ' '])),
        $refusedAt($ask('POST', 'v1/alfa/inventoryaudit/serve-first', ['order_id' => $noOrder, 'reason' => $run])),
    ], [[422, ['/reason']], [422, ['/reason']], [422, ['/item_id']], [422, ['/action']], [422, ['/reason']], [422, ['/line_id']], [422, ['/reason']], [409, ['']]]);

    $listedStock = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if (str_starts_with($entry['route']->getPattern(), 'v1/alfa/inventoryaudit')) {
            $listedStock[implode(',', $entry['route']->getMethods()) . ' ' . $entry['route']->getPattern()] = [$entry['route']->getController(), $entry['access']?->permissions];
        }
    }

    ksort($listedStock);
    $admin = ['core.admin'];
    check('[TP11] ★ the API routes page lists every stock check route, each running its task and asking Super User', $listedStock, [
        'GET v1/alfa/inventoryaudit' => ['inventoryaudit.displayItem', $admin],
        'GET v1/alfa/inventoryaudit/findings' => ['inventoryaudit.findings', $admin],
        'POST v1/alfa/inventoryaudit/recheck' => ['inventoryaudit.recheck', $admin],
        'POST v1/alfa/inventoryaudit/repair' => ['inventoryaudit.repair', $admin],
        'POST v1/alfa/inventoryaudit/repair-all' => ['inventoryaudit.repairAll', $admin],
        'POST v1/alfa/inventoryaudit/resolve-line' => ['inventoryaudit.resolveLine', $admin],
        'POST v1/alfa/inventoryaudit/serve-first' => ['inventoryaudit.serveFirst', $admin],
        'POST v1/alfa/inventoryaudit/write-off' => ['inventoryaudit.writeOff', $admin],
    ]);

    // [TP13] A location's capabilities, read as a list in the list and in the record alike.
    $locations = $ask('GET', 'v1/alfa/locations?list[limit]=100');
    $firstLocation = (array) ($locations['json']['data'][0] ?? []);
    $location = $ask('GET', 'v1/alfa/locations/' . (int) ($firstLocation['id'] ?? 0));
    $listedCapabilities = $firstLocation['attributes']['capabilities'] ?? null;
    check('[TP13] an inventory location\'s capabilities read as a list, in the list as in the record, the same list', [
        (int) $locations['status'], (int) $location['status'], \is_array($listedCapabilities) && array_is_list($listedCapabilities),
        $attributes($location)['capabilities'] ?? null,
    ], [200, 200, true, $listedCapabilities]);
} catch (\Throwable $e) {
    check('[run] the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [TP14] An extension's route as the application's router holds it (ApiRouteRegistrar::routeOf()), for routes accepted as
// a plugin declares them, and the Accept header negotiated over its formats exactly as Joomla's API application does
// (Negotiator::getBest(), the header against the route's formats; an empty header refused there, which registerFor()
// turns into any type first). No plugin is installed or asked: the declarations are made from routes written here.
$negotiate = static function (Route $route, string $accept): ?string {
    try {
        $best = (new Negotiator())->getBest($accept, (array) ($route->getDefaults()['format'] ?? []));
    } catch (InvalidArgument) {
        $best = null;
    }

    return $best instanceof Accept ? $best->getValue() : null;
};
$extRoutes = [];

foreach (['json' => ['application/json'], 'csv' => ['text/csv'], 'jsonapi' => null] as $word => $format) {
    $declared = ApiRouteRegistrar::accept(PluginId::from('alfa', 'tpext'), new Route(['GET'], 'v1/alfa/ext/tpext/' . $word, 'tpext.' . $word, [], [
        'component' => 'com_alfa',
        'alfa_permission' => 'alfa.tpext.read',
    ] + ($format === null ? [] : ['format' => $format])), $word);
    $extRoutes[$word] = $declared instanceof ApiRouteDeclaration ? $declared : null;
}

$asked = [];

foreach ($extRoutes as $word => $declaration) {
    if ($declaration === null) {
        $asked[$word] = 'refused by accept()';
        continue;
    }

    $route = ApiRouteRegistrar::routeOf($declaration);
    $asked[$word] = [
        'formats' => $route->getDefaults()['format'] ?? null,
        'api header' => $negotiate($route, ApiRouteRegistrar::JSONAPI),
        'own header' => $negotiate($route, $declaration->mediaType),
        'any type' => $negotiate($route, '*/*'),
        'plain JSON' => $negotiate($route, ApiRouteRegistrar::JSON),
        'html' => $negotiate($route, 'text/html'),
        'answers as' => ApiRouteRegistrar::ownFormat($declaration),
    ];
}

check('[TP14] ★ an extension\'s route takes the API\'s Accept header beside its own format and answers in its own format', $asked, [
    'json' => [
        'formats' => ['application/json', 'application/vnd.api+json'],
        'api header' => 'application/vnd.api+json',
        'own header' => 'application/json',
        'any type' => 'application/json',
        'plain JSON' => 'application/json',
        'html' => null,
        'answers as' => 'json',
    ],
    'csv' => [
        'formats' => ['text/csv', 'application/vnd.api+json'],
        'api header' => 'application/vnd.api+json',
        'own header' => 'text/csv',
        'any type' => 'text/csv',
        'plain JSON' => null,
        'html' => null,
        'answers as' => 'text/csv',
    ],
    'jsonapi' => [
        'formats' => ['application/vnd.api+json'],
        'api header' => 'application/vnd.api+json',
        'own header' => 'application/vnd.api+json',
        'any type' => 'application/vnd.api+json',
        'plain JSON' => null,
        'html' => null,
        'answers as' => 'jsonapi',
    ],
]);

// [TP12] Every tools and Dashboard route the API routes page lists, as the arms above asked it: none answered a server
// error. A server error is shown with the reference its answer carries and the line the shop's error log holds for it.
$errorLog = rtrim((string) $app->get('log_path', JPATH_ADMINISTRATOR . '/logs'), '/\\') . '/' . ErrorRecorder::FILE;
$logged = static function (string $reference) use ($errorLog): string {
    foreach ($reference !== '' && is_readable($errorLog) ? (file($errorLog, FILE_IGNORE_NEW_LINES) ?: []) : [] as $line) {
        if (str_contains($line, 'reference ' . $reference)) {
            return mb_substr($line, 0, 800);
        }
    }

    return 'no line in ' . ErrorRecorder::FILE;
};
$served = [];

foreach (ApiRouteRegistrar::collectCore() as $entry) {
    $route = $entry['route'];

    if (!str_starts_with($route->getPattern(), 'v1/alfa/tools') && !str_starts_with($route->getPattern(), 'v1/alfa/dashboard')) {
        continue;
    }

    $answers = [];

    foreach ($answered as [$method, $address, $status, $reference]) {
        if (\in_array($method, $route->getMethods(), true) && preg_match($route->getRegex(), $address) === 1) {
            $answers[] = $status >= 500 ? $status . ' ' . $address . ', reference ' . ($reference !== '' ? $reference : 'none') . ': ' . $logged($reference) : 'answered';
        }
    }

    $served[implode(',', $route->getMethods()) . ' ' . $route->getPattern()] = $answers === [] ? ['not asked'] : array_values(array_unique($answers));
}

ksort($served);
check('[TP12] ★ every tools and Dashboard route answered without a server error (a 500 shown with its reference and the error log\'s line)', $served, array_fill_keys(array_keys($served), ['answered']));

// [TP9]
check('[TP9] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_values($logs ?: [[]])))), []);
$after = $census();
$moved = [];

foreach ($before as $key => $countBefore) {
    if (($after[$key] ?? null) !== $countBefore && !BackgroundTables::owns(table: $key, prefix: $p) && $key !== $p . 'alfa_action_once') {
        $moved[$key] = [$countBefore, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [TP9] {$busy}\n";
}

check('[TP9] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);

// The one-time keys: a claim the run left, or one gone that the shop still keeps, is the run's; a claim older than the
// shop keeps them went with the clean-up the run's own claims ran.
$claimsAfter = $claims();
$keepDays = (int) (new ReflectionClassConstant(ActionRegistry::class, 'ONCE_KEEP_DAYS'))->getValue();
$expiredBefore = gmdate('Y-m-d H:i:s', time() - $keepDays * 86400);
$claimsGone = array_diff_key($claimsBefore, $claimsAfter);
$claimsExpired = array_filter($claimsGone, static fn (string $claimed): bool => $claimed < $expiredBefore);

if ($claimsExpired !== []) {
    echo '  note [TP9] the shop\'s clean-up removed ' . \count($claimsExpired) . " one-time key claim(s) older than {$keepDays} days while the run claimed its keys\n";
}

check('[TP9] the one-time keys: none the run claimed is left, and none the shop still keeps is gone', [
    array_keys(array_diff_key($claimsAfter, $claimsBefore)), array_keys(array_diff_key($claimsGone, $claimsExpired)),
], [[], []]);

echo "\ntools parity rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

<?php

/**
 * The System and Tools screens' buttons over REST, each run by the code the button runs: the document types and series,
 * and (as each part of the work lands) the Background screen's actions, the outgoing notifications, the tools, the media
 * tool, the dashboard, Alfa's extensions and the inventory audit.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as the shop's first active Super User with its API token. A request in another process
 * reads only what is committed, so the fixtures are committed: a document type of the run's own (informational, not a
 * core type, no provider), the series the run makes over REST, and tasks of the run's own written as the work writes
 * them (a failed single of a work no handler has, a failed job of an extension that does not exist, and a job of the
 * same work waiting until 2999). While the job waits again every tick is paused (runner.paused_until, put back after),
 * so no runner takes it between two requests. Everything is removed by id on every exit path, and the tasks needing
 * attention are counted again after.
 *
 *   [TP1]  ★ document types: listed; one of the run's edited (its colour) and unpublished by PATCH, as its form and the
 *          list's Unpublish; a core type's delete refused (409, kept); the run's deleted (204, gone); Sync providers by
 *          POST documenttypes/sync answers meta.sync (registered, errors by provider)
 *   [TP2]  ★ document series: made by POST (201, Location), read with positions an object, its places' texts written
 *          by language and kept by a PATCH that leaves them out; listed by its type and its code with its documents'
 *          count; a sort the list does not offer refused (400); unpublished by PATCH; deleted (204, gone)
 *   [TP3]  ★ the Background screen's actions on tasks of the run's own: Resend and Run again of a single whose work
 *          offers neither refused (409, kept failed); Mark resolved without a reason refused at /reason (422), with one
 *          200 resolved with meta.message (a key the body does not take a warning), again 409; the list's Delete of a
 *          finished entry 204, again 404, of one still waiting 409 (kept); Retry of a failed job while another job of
 *          the same work waits refused (409, kept failed), then 200 back in the queue; Cancel without a reason 422 at
 *          /reason, with one 200 cancelled
 *   [TP9]  no PHP warning or error in any request; nothing of the run is left: every table holds exactly the rows it
 *          held, counted on a second connection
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

use Alfa\Component\Alfa\Administrator\Helper\DocumentHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAttention;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseFactory;
use Joomla\Session\SessionInterface;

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

$before = $census();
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

/** One request as a REST client sends it, its PHP problems kept. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    return $answer;
};

// The run's rows, removed by id on every exit path. An empty list skips its statement.
$owned = ['types' => [], 'series' => [], 'tasks' => [], 'pause' => null];
$teardown = static function () use (&$owned, $db, $p, $typeNames, $since, $api): void {
    $logged = [];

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
$errors = static fn (array $answer): array => array_map(
    static fn (array $error): string => (int) ($error['code'] ?? 0) . ' ' . (string) ($error['source']['pointer'] ?? ''),
    (array) ($answer['json']['errors'] ?? []),
);
$ids = static fn (array $answer): array => array_map(static fn (array $one): int => (int) ($one['id'] ?? 0), (array) ($answer['json']['data'] ?? []));
$count = static fn (string $sql): int => (int) $oracle->setQuery($sql)->loadResult();

try {
    // [TP1] Document types: a type of the run's own, informational, no provider, named in every language.
    $type = (object) ['alias' => 'suite.' . strtolower($run), 'family' => 'informational', 'quantity_pool' => 'none', 'shows_prices' => 0,
        'movement_mode' => 'none', 'requires_original' => 'no', 'corrects' => '', 'requires_buyer_tax_id' => 0, 'stock_effect' => 'none',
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
    check('[TP2] ★ made: 201, Location, its code, positions an object (a refusal\'s sentence shown when it is refused)', [
        (int) $made['status'], ApiCall::errorTitle($made), $seriesId > 0, str_ends_with((string) ($made['headers']['location'] ?? ''), '/v1/alfa/documentseries/' . $seriesId),
        (string) ($attributes($made)['code'] ?? ''), $attributes($made)['positions'] ?? null,
    ], [201, '', true, true, 'S' . $run, []]);

    $placed = $ask('PATCH', $seriesRoute, ['positions' => [$defaultTag => ['footer' => $run . ' footer']]]);
    $retitled = $ask('PATCH', $seriesRoute, ['title' => $run . ' series renamed']);
    check('[TP2] ★ a place\'s text written by language, kept by a PATCH that leaves positions out', [
        (int) $placed['status'], (string) ($attributes($placed)['positions'][$defaultTag]['footer'] ?? ''),
        (int) $retitled['status'], (string) ($attributes($retitled)['title'] ?? ''), (string) ($attributes($retitled)['positions'][$defaultTag]['footer'] ?? ''),
    ], [200, $run . ' footer', 200, $run . ' series renamed', $run . ' footer']);

    $byType = $ask('GET', 'v1/alfa/documentseries?filter[doc_type]=' . rawurlencode(DocumentHelper::TYPE_RETAIL_RECEIPT) . '&filter[search]=S' . $run);
    $listedRow = ((array) ($byType['json']['data'] ?? []))[0]['attributes'] ?? [];
    check('[TP2] ★ listed by its type and its code, with its documents\' count; a sort the list does not offer refused', [
        (int) $byType['status'], $ids($byType), (int) ($listedRow['documents_count'] ?? -1), (int) $ask('GET', 'v1/alfa/documentseries?list[ordering]=nosuch')['status'],
    ], [200, [$seriesId], 0, 400]);

    $unpublished = $ask('PATCH', $seriesRoute, ['state' => 0]);
    $gone = $ask('DELETE', $seriesRoute);
    check('[TP2] ★ unpublished by PATCH; deleted: 204, gone', [
        (int) $unpublished['status'], (int) ($attributes($unpublished)['state'] ?? -9), (int) $gone['status'], $count("SELECT COUNT(*) FROM `{$p}alfa_document_series` WHERE id = {$seriesId}"),
    ], [200, 0, 204, 0]);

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
} catch (\Throwable $e) {
    check('[run] the run went through', $e::class . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [TP9]
check('[TP9] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_values($logs ?: [[]])))), []);
$after = $census();
$moved = [];

foreach ($before as $key => $countBefore) {
    if (($after[$key] ?? null) !== $countBefore && !BackgroundTables::owns(table: $key, prefix: $p)) {
        $moved[$key] = [$countBefore, $after[$key] ?? null];
    }
}

$busy = BackgroundTables::movedLine(before: $before, after: $after, prefix: $p);

if ($busy !== '') {
    echo "  note [TP9] {$busy}\n";
}

check('[TP9] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection)', $moved, []);

echo "\ntools parity rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

<?php

/**
 * The shop's webhooks over REST, as System > Webhooks keeps them: made, read, changed and deleted through the screen's
 * model and form; the signing secret given once, in the answer to the request that made it, never in a read or a list;
 * New secret, stopping the replaced secret and the test as the screen's buttons; the deliveries read as the Deliveries
 * tab reads them and acted on as Outgoing notifications acts on them.
 *
 * WHAT IT DRIVES. Real requests (harness/ApiCall.php and ApiCallWorker.php): the API application as api/index.php runs
 * it, in a process of its own, as a Super User of the run's own with an API token of its own. The webhooks are the
 * run's copy of the shop's (harness/ProcessSeam.php), with the deliveries, the task queue and the bells the seam holds
 * empty, and read back: every request holds the run's copies, says what it wrote there, and the suite holds it for
 * itself and the next request (ProcessSeam::readBack(), carry()). The run's webhook, made, changed and deleted over
 * REST, lives in those copies only: the shop's runner never sees it, the shop's changes are never written for it, and
 * the shop's webhooks are never touched. A save over REST checks its address resolves to public addresses, so the
 * webhook the saves make and change is at https://example.com, a name reserved for examples (RFC 2606), and nothing but
 * that lookup leaves the server: no save, no secret and no state change sends anything, the test's arm moves the
 * address to a loopback one first, which the address guard refuses before anything leaves, and the arms that save it
 * check that the copies hold no delivery and no delivery job for it. A save at a .invalid address is refused. Its
 * deliveries are rows of the run's own in the copies, about orders and a product past the highest ids. What the API's
 * saves wrote to Joomla's action log is removed on every exit path.
 *
 *   [WH1] ★ a POST makes a webhook: 201, Location; the answer carries its signing secret (64 hexadecimal digits), the
 *         one the shop keeps sealed; its status and topics as sent, its changes per request the form's default; one at
 *         a .invalid address is refused (422 at /url, naming the address) and nothing is made; no delivery is owed it
 *   [WH2] ★ a read and the list carry has_secret and never the secret; the list finds it by filter[search] and
 *         filter[state]; a filter[state] that is neither 1 nor 0 answers 400
 *   [WH3] ★ a PATCH changes its name and topics (kept in the shop's order) and never its secret; one that leaves the
 *         topics out keeps them; a secret, a new_secret, topics that are not the shop's or none, an http address and a
 *         .invalid one (422 at /url, naming the address) are refused and change nothing; no delivery is owed it
 *   [WH4] ★ New secret, overlap: 200, a new secret in the answer, the one kept; the replaced secret still signs until
 *         overlap_until, about 24 hours on; a read after it carries no secret
 *   [WH5] ★ Stop the old secret now: 200, overlap_until null, the replaced secret gone; asked again, 409
 *   [WH6] New secret, now: a new secret and no overlap; a rotation that is neither answers 422 and changes nothing;
 *         ★ New secret of a webhook whose stored address the guard refuses answers 409 naming the address (the shop's
 *         data stands in the way) and changes nothing
 *   [WH7] ★ Send test: an address the guard refuses answers 200 with meta.test ok false and the reason, noted as the
 *         webhook's last attempt; nothing leaves
 *   [WH8] ★ the deliveries: listed newest first with what each is about, its state and whether Try again now applies;
 *         filter[work] narrows them, an unknown one answers 400; one change read by its id; a change of no such id 404
 *   [WH9] ★ Try again now: a change given up goes back in the queue, a change waiting out its wait is due now, a change
 *         sent answers 409 and stays
 *   [WH10] Retry and Discard on the changes given up: meta says how many; Delete a finished change 204, one waiting 409
 *   [WH11] ★ the API routes page lists every route with the permission it asks: Webhooks: View, Create, Edit, Delete,
 *          Change State for the list's Enable and Pause, and Use Maintenance Tools for the deliveries' actions
 *   [WH12] ★ a DELETE removes the webhook with every change it was owed: 204; asked again, 404
 *   [WH13] no PHP warning or error in any request; nothing of the run is left: every table holds exactly the rows it
 *          held, read on a second connection, no table of the run is left, and no shop row changed
 *          (ProcessSeam::untouched()); no line of the run's user is left in the action log and no job it queued in the
 *          queue, which the count leaves out; a line of the run's user and a job it queued, each left behind for a
 *          moment, turn it red
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/api/webhooks-rest-suite.php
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
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/ProcessSeam.php';
CliSessionRow::watch();

use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRegistrar;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundAddressRefused;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundDelivery;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretVault;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\OutboundDeliveryJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

\defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_ADMINISTRATOR') || \define('JPATH_COMPONENT_ADMINISTRATOR', JPATH_ADMINISTRATOR . '/components/com_alfa');
\defined('JPATH_COMPONENT_SITE') || \define('JPATH_COMPONENT_SITE', JPATH_SITE . '/components/com_alfa');

$db = $container->get('DatabaseDriver');
$p = $db->getPrefix();
$conf = $app->getConfig();
$oracle = BackgroundTables::second();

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

echo "The shop's webhooks over REST\n", str_repeat('=', 70), "\n";

/** Every table's row count, on the second connection, without the rows of the run's own users (BackgroundTables::rows()). */
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $p);

$before = $census();
$run = 'WH' . strtoupper(bin2hex(random_bytes(3)));
$since = (string) $db->setQuery('SELECT UTC_TIMESTAMP()')->loadResult();
// The run's own Super User is made before the seam holds anything: it is a row of the shop's users, removed by close().
$api = ApiCall::open($db, (string) $app->get('secret'));
register_shutdown_function(static fn () => $api->close());

// The webhooks are this process's copy, read back from every request (the header).
ProcessSeam::engage($db, 'alfa_outbound_consumers');
ProcessSeam::readBack('alfa_outbound_consumers');

// What the API's saves of the run's webhooks wrote to Joomla's action log as the run's user, removed on every exit
// path; the webhooks themselves, their deliveries, notices and delivery jobs live in the run's copies.
/** @var array{webhooks: list<int>, user: int} $owned */
$owned = ['webhooks' => [], 'user' => $api->userId];
$teardown = static function () use (&$owned, $db, $p, $since): void {
    $ids = array_values(array_filter(array_map('intval', $owned['webhooks']), static fn (int $id): bool => $id > 0));

    if ($ids === []) {
        return;
    }

    $db->setQuery(
        "DELETE FROM `{$p}action_logs` WHERE extension = 'com_alfa' AND item_id IN (" . implode(',', $ids) . ') AND user_id = ' . (int) $owned['user']
        . ' AND log_date >= ' . $db->quote($since),
    )->execute();
    $owned['webhooks'] = [];
};
register_shutdown_function($teardown);

$logs = [];

/** One request as a REST client sends it, its PHP problems kept, what it wrote to the webhooks, their deliveries, the bells and the queue held for the suite and the next request. */
$ask = static function (string $method, string $route, ?array $body = null) use ($api, &$logs): array {
    $answer = $api->request($method, $route, $body, raw: true);
    $logs[] = $answer['log'];

    foreach (['alfa_outbound_consumers', 'alfa_outbound_deliveries', 'alfa_notifications', 'alfa_tasks'] as $table) {
        ProcessSeam::carry($answer['runner'], $table);
    }

    return $answer;
};
$attributes = static fn (array $answer): array => (array) ($answer['json']['data']['attributes'] ?? []);
// One attribute of an answer's record as sent, null included; 'absent' when the record does not carry it.
$attr = static fn (array $answer, string $key): mixed => \array_key_exists($key, $attributes($answer)) ? $attributes($answer)[$key] : 'absent';
$error = static fn (array $answer): string => ApiCall::errorTitle($answer);
/** A refusal as the API answers it: its status, its pointer, whether its sentence names the refused address. */
$refusedAt = static fn (array $answer, string $sentence): array => [
    (int) $answer['status'], (string) ($answer['json']['errors'][0]['source']['pointer'] ?? ''), str_contains(ApiCall::errorTitle($answer), $sentence),
];
$row = static fn (int $id): array => (array) ($db->setQuery('SELECT * FROM ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' WHERE id = ' . $id)->loadAssoc() ?: []);
$delivery = static fn (int $id): array => (array) ($db->setQuery('SELECT * FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE id = ' . $id)->loadAssoc() ?: []);
// What the run's copies owe a webhook: its deliveries and the job that would send them.
$owedTo = static fn (int $id): array => [
    (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE consumer_id = ' . $id)->loadResult(),
    (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE scope_key = ' . $db->quote(OutboundDeliveryJob::NAME . ':' . $id))->loadResult(),
];
// A save over REST checks its address resolves to public addresses: a .invalid host never does.
$invalidAddress = 'https://' . strtolower($run) . '.invalid/hook';
$addressRefused = Text::sprintf('COM_ALFA_WEBHOOK_ERROR_URL', Text::_(OutboundAddressRefused::NOT_PUBLIC));
$opened = static function (string $kept): string {
    try {
        return WebhookSecretVault::open(kept: $kept);
    } catch (\Throwable) {
        return '';
    }
};
$address = 'https://example.com/alfa-suite-' . strtolower($run);

try {
    // [WH1]
    $invalid = $ask('POST', 'v1/alfa/webhooks', ['name' => $run . ' invalid', 'url' => $invalidAddress, 'topics' => [OutboundTopics::STOCK], 'state' => 0]);
    check('[WH1] ★ a POST at a .invalid address is refused at /url, naming the address, and nothing is made', [
        $refusedAt($invalid, $addressRefused),
        (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' WHERE name = ' . $db->quote($run . ' invalid'))->loadResult(),
    ], [[422, '/url', true], 0]);

    $made = $ask('POST', 'v1/alfa/webhooks', ['name' => $run . ' hook', 'url' => $address, 'topics' => [OutboundTopics::ORDER_STATUS, OutboundTopics::STOCK], 'state' => 0]);
    $id = (int) ($made['json']['data']['id'] ?? 0);

    if ($id > 0) {
        $owned['webhooks'][] = $id;
    }

    $first = (string) ($attributes($made)['secret'] ?? '');
    $stored = $row($id);
    check('[WH1] ★ a POST makes the webhook: 201 and its address in Location', [$made['status'], $error($made), $id > 0,
        str_ends_with((string) ($made['headers']['location'] ?? ''), '/v1/alfa/webhooks/' . $id)], [201, '', true, true]);
    check('[WH1] ★ the answer carries its signing secret, 64 hexadecimal digits, the one the shop keeps sealed', [
        preg_match('/^[0-9a-f]{64}$/D', $first) === 1, str_starts_with((string) ($stored['secret'] ?? ''), 'v1:'), $first !== '' && $opened((string) ($stored['secret'] ?? '')) === $first,
    ], [true, true, true]);
    check('[WH1] its status and topics as sent (in the shop\'s order), its changes per request the form\'s default', [
        $attr($made, 'state'), $attr($made, 'topics'), $attr($made, 'batch_size'), $attr($made, 'has_secret'), (string) ($stored['kind'] ?? ''),
    ], [0, [OutboundTopics::STOCK, OutboundTopics::ORDER_STATUS], 100, true, OutboundConsumers::KIND_WEBHOOK]);
    check('[WH1] the webhook is the run\'s copy\'s alone, and its save owes it no delivery and no delivery job', [$id > ProcessSeam::base(), $owedTo($id)], [true, [0, 0]]);

    // [WH2]
    $read = $ask('GET', 'v1/alfa/webhooks/' . $id);
    $listed = $ask('GET', 'v1/alfa/webhooks?filter[search]=' . rawurlencode($run) . '&filter[state]=0');
    $enabledOnly = $ask('GET', 'v1/alfa/webhooks?filter[search]=' . rawurlencode($run) . '&filter[state]=1');
    check('[WH2] ★ a read carries has_secret and never the secret', [$read['status'], $attributes($read)['has_secret'] ?? null,
        \array_key_exists('secret', $attributes($read)), str_contains($read['body'], $first)], [200, true, false, false]);
    check('[WH2] ★ the list finds it by filter[search] and filter[state], without the secret', [
        $listed['status'], array_map(static fn (array $one): int => (int) $one['id'], (array) ($listed['json']['data'] ?? [])),
        (array) ($listed['json']['data'][0]['attributes']['topics'] ?? []), str_contains($listed['body'], $first), (array) ($enabledOnly['json']['data'] ?? []),
    ], [200, [$id], [OutboundTopics::STOCK, OutboundTopics::ORDER_STATUS], false, []]);
    check('[WH2] a filter[state] that is neither 1 nor 0 answers 400', $ask('GET', 'v1/alfa/webhooks?filter[state]=7')['status'], 400);

    // [WH3]
    $patched = $ask('PATCH', 'v1/alfa/webhooks/' . $id, ['name' => $run . ' renamed', 'topics' => [OutboundTopics::PRICE, OutboundTopics::ORDER_CREATED]]);
    check('[WH3] ★ a PATCH changes its name and topics, kept in the shop\'s order, and never its secret', [
        $patched['status'], $error($patched), $attributes($patched)['name'] ?? null, $attributes($patched)['topics'] ?? null,
        $row($id)['secret'] ?? null, \array_key_exists('secret', $attributes($patched)),
    ], [200, '', $run . ' renamed', [OutboundTopics::PRICE, OutboundTopics::ORDER_CREATED], $stored['secret'] ?? null, false]);
    $kept = $ask('PATCH', 'v1/alfa/webhooks/' . $id, ['batch_size' => 40]);
    check('[WH3] a PATCH that leaves the topics out keeps them', [$kept['status'], $attributes($kept)['topics'] ?? null, $attributes($kept)['batch_size'] ?? null],
        [200, [OutboundTopics::PRICE, OutboundTopics::ORDER_CREATED], 40]);
    $refusedSecret = $ask('PATCH', 'v1/alfa/webhooks/' . $id, ['secret' => str_repeat('a', 64)]);
    $refusedNew = $ask('PATCH', 'v1/alfa/webhooks/' . $id, ['new_secret' => 1]);
    $refusedTopic = $ask('PATCH', 'v1/alfa/webhooks/' . $id, ['topics' => ['stock', 'stok']]);
    $refusedNone = $ask('PATCH', 'v1/alfa/webhooks/' . $id, ['topics' => []]);
    $refusedHttp = $ask('PATCH', 'v1/alfa/webhooks/' . $id, ['url' => 'http://example.com/alfa-suite']);
    $refusedInvalid = $ask('PATCH', 'v1/alfa/webhooks/' . $id, ['url' => $invalidAddress]);
    $after = $row($id);
    check('[WH3] ★ a secret, a new_secret, a topic not the shop\'s, no topic, an http address and a .invalid one are refused', [
        [$refusedSecret['status'], str_contains($error($refusedSecret), 'secret')], [$refusedNew['status'], str_contains($error($refusedNew), 'new_secret')],
        [$refusedTopic['status'], str_contains($error($refusedTopic), 'stok')], $refusedNone['status'], \in_array($refusedHttp['status'], [400, 422], true),
        $refusedAt($refusedInvalid, $addressRefused),
    ], [[422, true], [422, true], [422, true], 422, true, [422, '/url', true]]);
    check('[WH3] ★ and change nothing; the saves owe it no delivery and no delivery job', [$after['secret'] ?? null, $after['topics'] ?? null, $after['url'] ?? null, $owedTo($id)],
        [$stored['secret'] ?? null, OutboundTopics::PRICE . ',' . OutboundTopics::ORDER_CREATED, $address, [0, 0]]);

    // [WH4]
    $rotated = $ask('POST', 'v1/alfa/webhooks/' . $id . '/secret', ['rotation' => 'overlap']);
    $second = (string) ($attributes($rotated)['secret'] ?? '');
    $now = $row($id);
    $overlapHours = (int) $db->setQuery('SELECT TIMESTAMPDIFF(HOUR, UTC_TIMESTAMP(6), ' . $db->quote((string) ($now['previous_until'] ?? '')) . ')')->loadResult();
    check('[WH4] ★ New secret: 200, a new secret in the answer, the one kept', [$rotated['status'], $error($rotated), preg_match('/^[0-9a-f]{64}$/D', $second) === 1,
        $second !== $first, $opened((string) ($now['secret'] ?? '')) === $second], [200, '', true, true, true]);
    check('[WH4] ★ the replaced secret still signs beside it until overlap_until, about 24 hours on', [$opened((string) ($now['previous_secret'] ?? '')) === $first,
        !\in_array($attr($rotated, 'overlap_until'), [null, 'absent'], true), $overlapHours >= 23 && $overlapHours <= 24], [true, true, true]);
    $reread = $ask('GET', 'v1/alfa/webhooks/' . $id);
    check('[WH4] a read after it carries no secret', [\array_key_exists('secret', $attributes($reread)), str_contains($reread['body'], $second)], [false, false]);

    // [WH5]
    $stopped = $ask('DELETE', 'v1/alfa/webhooks/' . $id . '/secret/previous');
    check('[WH5] ★ Stop the old secret now: 200, overlap_until null, the replaced secret gone, the secret kept', [$stopped['status'], $error($stopped),
        $attr($stopped, 'overlap_until'), (string) ($row($id)['previous_secret'] ?? 'x'),
        $opened((string) ($row($id)['secret'] ?? '')) === $second], [200, '', null, '', true]);
    check('[WH5] asked again, nothing signs beside it: 409', $ask('DELETE', 'v1/alfa/webhooks/' . $id . '/secret/previous')['status'], 409);

    // [WH6]
    $replaced = $ask('POST', 'v1/alfa/webhooks/' . $id . '/secret', ['rotation' => 'now']);
    $third = (string) ($attributes($replaced)['secret'] ?? '');
    check('[WH6] New secret, now: a new secret and no overlap', [$replaced['status'], $third !== '' && $third !== $second, $attr($replaced, 'overlap_until'),
        (string) ($row($id)['previous_secret'] ?? 'x'), $opened((string) ($row($id)['secret'] ?? '')) === $third], [200, true, null, '', true]);
    $sealed = (string) ($row($id)['secret'] ?? '');
    $refusedRotation = $ask('POST', 'v1/alfa/webhooks/' . $id . '/secret', ['rotation' => 'later']);
    check('[WH6] a rotation that is neither answers 422 and changes nothing; the secrets\' saves owe it no delivery and no delivery job', [$refusedRotation['status'], str_contains($error($refusedRotation), 'rotation'),
        (string) ($row($id)['secret'] ?? '') === $sealed, $owedTo($id)], [422, true, true, [0, 0]]);

    // A stored address the guard refuses: New secret is refused, the shop's data standing in the way (no address was
    // sent), and Send test stops before anything leaves.
    ProcessSeam::update('alfa_outbound_consumers', ['url' => 'https://127.0.0.1/alfa-suite'], ['id' => $id]);
    $refusedStored = $ask('POST', 'v1/alfa/webhooks/' . $id . '/secret', ['rotation' => 'now']);
    check('[WH6] ★ New secret of a webhook whose stored address the guard refuses: 409 naming the address; the secret kept, nothing owed it', [
        $refusedAt($refusedStored, $addressRefused), (string) ($row($id)['secret'] ?? '') === $sealed, $owedTo($id),
    ], [[409, '', true], true, [0, 0]]);

    // [WH7]
    $tested = $ask('POST', 'v1/alfa/webhooks/' . $id . '/test');
    $test = (array) ($tested['json']['meta']['test'] ?? []);
    check('[WH7] ★ Send test: 200, meta.test ok false with the reason in words, noted as the last attempt; nothing is owed it', [
        $tested['status'], $test['ok'] ?? null, ($test['result'] ?? '') !== '' && ($test['result'] ?? '') !== OutboundAddressRefused::NOT_PUBLIC,
        (string) ($row($id)['last_result'] ?? ''), (int) ($row($id)['last_ok'] ?? -1), $attr($tested, 'last_ok'), $owedTo($id),
    ], [200, false, true, OutboundAddressRefused::NOT_PUBLIC, 0, false, [0, 0]]);
    ProcessSeam::update('alfa_outbound_consumers', ['url' => $address], ['id' => $id]);

    // [WH8] The run's deliveries: orders and a product past the highest ids.
    $order = (int) $db->setQuery('SELECT COALESCE(MAX(id), 0) FROM ' . $db->quoteName('#__alfa_orders'))->loadResult() + 5001;
    $product = (int) $db->setQuery('SELECT COALESCE(MAX(id), 0) FROM ' . $db->quoteName('#__alfa_items'))->loadResult() + 5001;
    // Written through the seam, so every request holds them; UTC moments read from the server, as the shop writes them.
    $at = static fn (string $offset = ''): string => (string) $db->setQuery('SELECT UTC_TIMESTAMP(6)' . $offset)->loadResult();
    $write = static fn (string $topic, int $subject, string $state, array $more): int => ProcessSeam::insert('alfa_outbound_deliveries', [
        'consumer_id' => $id, 'topic' => $topic, 'subject_id' => $subject, 'unit_id' => 0, 'payload' => $topic === OutboundTopics::ORDER_STATUS ? '1:2' : '',
        'state' => $state, 'created' => $at(),
    ] + $more);
    $given = $write(OutboundTopics::ORDER_STATUS, $order, OutboundDelivery::STATE_DEAD, ['attempts' => 7, 'last_error' => 'HTTP 500', 'dead_at' => $at()]);
    $waiting = $write(OutboundTopics::ORDER_STATUS, $order + 1, OutboundDelivery::STATE_PENDING, ['attempts' => 2, 'next_attempt_at' => $at(' + INTERVAL 1 HOUR'), 'last_error' => 'HTTP 503']);
    $sent = $write(OutboundTopics::ORDER_CREATED, $order + 2, OutboundDelivery::STATE_SENT, ['sent_at' => $at(), 'sent_json' => '{"id":1,"topic":"order.created"}']);
    $stock = $write(OutboundTopics::STOCK, $product, OutboundDelivery::STATE_DEAD, ['attempts' => 7, 'last_error' => 'HTTP 404', 'dead_at' => $at()]);
    $deliveries = $ask('GET', 'v1/alfa/webhooks/' . $id . '/deliveries');
    $rows = [];

    foreach ((array) ($deliveries['json']['data'] ?? []) as $one) {
        $rows[(int) $one['id']] = [$one['attributes']['topic'] ?? null, $one['attributes']['state'] ?? null, $one['attributes']['retriable'] ?? null];
    }

    check('[WH8] ★ the deliveries, newest first, with what each is about, its state and whether Try again now applies', [$deliveries['status'], array_keys($rows), $rows], [200,
        [$stock, $sent, $waiting, $given], [
            $stock => [OutboundTopics::STOCK, OutboundDelivery::STATE_DEAD, true], $sent => [OutboundTopics::ORDER_CREATED, OutboundDelivery::STATE_SENT, false],
            $waiting => [OutboundTopics::ORDER_STATUS, OutboundDelivery::STATE_PENDING, true], $given => [OutboundTopics::ORDER_STATUS, OutboundDelivery::STATE_DEAD, true],
        ]]);
    $attention = $ask('GET', 'v1/alfa/webhooks/' . $id . '/deliveries?filter[work]=attention');
    check('[WH8] filter[work] narrows them; an unknown one answers 400, and so does a sort the list does not offer', [
        array_map(static fn (array $one): int => (int) $one['id'], (array) ($attention['json']['data'] ?? [])), $ask('GET', 'v1/alfa/webhooks/' . $id . '/deliveries?filter[work]=lost')['status'],
        $ask('GET', 'v1/alfa/webhooks/' . $id . '/deliveries?list[ordering]=topic')['status'],
    ], [[$stock, $given], 400, 400]);
    $one = $ask('GET', 'v1/alfa/webhooks/' . $id . '/deliveries/' . $sent);
    $missing = (int) $db->setQuery('SELECT COALESCE(MAX(id), 0) FROM ' . $db->quoteName(OutboundFeed::DELIVERIES))->loadResult() + 1000;
    check('[WH8] ★ one change read by its id, with what was sent; a change of no such id 404', [$one['status'], $attributes($one)['subject_id'] ?? null,
        $attributes($one)['sent']['topic'] ?? null, $attributes($one)['consumer_id'] ?? null, $attributes($one)['consumer_kind'] ?? null, $ask('GET', 'v1/alfa/webhooks/' . $id . '/deliveries/' . $missing)['status']],
        [200, $order + 2, OutboundTopics::ORDER_CREATED, $id, OutboundConsumers::KIND_WEBHOOK, 404]);

    // [WH9]
    $back = $ask('POST', 'v1/alfa/webhooks/' . $id . '/deliveries/' . $given . '/retry');
    check('[WH9] ★ Try again now on a change given up: back in the queue, its attempts reset', [$back['status'], $back['json']['meta']['outcome']['code'] ?? null,
        $delivery($given)['state'] ?? null, (int) ($delivery($given)['attempts'] ?? -1)], [200, OutboundConsumers::ROW_BACK, OutboundDelivery::STATE_PENDING, 0]);
    $due = $ask('POST', 'v1/alfa/webhooks/' . $id . '/deliveries/' . $waiting . '/retry');
    // Due now is a next attempt of NULL: a row not found reads absent (?? would read the NULL as absent too).
    $dueRow = $delivery($waiting);
    check('[WH9] ★ on a change waiting out its wait: due now, its attempts kept', [$due['status'], $due['json']['meta']['outcome']['code'] ?? null,
        \array_key_exists('next_attempt_at', $dueRow) ? $dueRow['next_attempt_at'] : 'absent', (int) ($dueRow['attempts'] ?? -1)], [200, OutboundConsumers::ROW_DUE, null, 2]);
    $notWaiting = $ask('POST', 'v1/alfa/webhooks/' . $id . '/deliveries/' . $sent . '/retry');
    check('[WH9] ★ on a change sent: 409, and it stays', [$notWaiting['status'], $delivery($sent)['state'] ?? null], [409, OutboundDelivery::STATE_SENT]);

    // [WH10]
    $retried = $ask('POST', 'v1/alfa/webhooks/' . $id . '/deliveries/retry');
    check('[WH10] Retry puts the changes given up back in the queue and says how many', [$retried['status'], $retried['json']['meta']['retry']['back'] ?? null,
        $retried['json']['meta']['retry']['more'] ?? null, $delivery($stock)['state'] ?? null], [200, 1, false, OutboundDelivery::STATE_PENDING]);
    ProcessSeam::update('alfa_outbound_deliveries', ['state' => OutboundDelivery::STATE_DEAD, 'pending' => null, 'dead_at' => $at()], ['id' => $stock]);
    $discarded = $ask('POST', 'v1/alfa/webhooks/' . $id . '/deliveries/discard');
    check('[WH10] Discard leaves them unsent and says how many', [$discarded['status'], $discarded['json']['meta']['discard']['discarded'] ?? null, $delivery($stock)['state'] ?? null],
        [200, 1, OutboundDelivery::STATE_DISCARDED]);
    $keptWaiting = $ask('DELETE', 'v1/alfa/webhooks/' . $id . '/deliveries/' . $waiting);
    $deletedSent = $ask('DELETE', 'v1/alfa/webhooks/' . $id . '/deliveries/' . $sent);
    check('[WH10] Delete: a change waiting 409 and kept, a finished one 204 and gone', [$keptWaiting['status'], $delivery($waiting) !== [], $deletedSent['status'], $delivery($sent)],
        [409, true, 204, []]);

    // [WH11]
    $listedRoutes = [];

    foreach (ApiRouteRegistrar::collectCore() as $entry) {
        if (str_starts_with($entry['route']->getPattern(), 'v1/alfa/webhooks')) {
            $listedRoutes[implode(',', $entry['route']->getMethods()) . ' ' . $entry['route']->getPattern()] = $entry['access']?->permissions;
        }
    }

    ksort($listedRoutes);
    check('[WH11] ★ the API routes page lists every route with the permission it asks', $listedRoutes, [
        'DELETE v1/alfa/webhooks/:id' => ['alfa.webhooks.delete'],
        'DELETE v1/alfa/webhooks/:id/deliveries/:deliveryId' => ['alfa.tools'],
        'DELETE v1/alfa/webhooks/:id/secret/previous' => ['alfa.webhooks.edit'],
        'GET v1/alfa/webhooks' => ['alfa.webhooks.view'],
        'GET v1/alfa/webhooks/:id' => ['alfa.webhooks.view'],
        'GET v1/alfa/webhooks/:id/deliveries' => ['alfa.webhooks.view'],
        'GET v1/alfa/webhooks/:id/deliveries/:deliveryId' => ['alfa.webhooks.view'],
        'PATCH v1/alfa/webhooks/:id' => ['alfa.webhooks.edit'],
        'POST v1/alfa/webhooks' => ['alfa.webhooks.create'],
        'POST v1/alfa/webhooks/:id/deliveries/:deliveryId/retry' => ['alfa.tools'],
        'POST v1/alfa/webhooks/:id/deliveries/discard' => ['alfa.tools'],
        'POST v1/alfa/webhooks/:id/deliveries/retry' => ['alfa.tools'],
        'POST v1/alfa/webhooks/:id/secret' => ['alfa.webhooks.edit'],
        'POST v1/alfa/webhooks/:id/test' => ['alfa.webhooks.edit'],
        'POST v1/alfa/webhooks/state' => ['alfa.webhooks.edit.state'],
    ]);

    // [WH12]
    $gone = $ask('DELETE', 'v1/alfa/webhooks/' . $id);
    $owed = $owedTo($id)[0];
    check('[WH12] ★ a DELETE removes the webhook with every change it was owed: 204', [$gone['status'], $row($id), $owed], [204, [], 0]);
    check('[WH12] asked again, 404', [$ask('DELETE', 'v1/alfa/webhooks/' . $id)['status'], $ask('GET', 'v1/alfa/webhooks/' . $id)['status']], [404, 404]);
} catch (\Throwable $e) {
    check('[WH0] the run reached its arms', \get_class($e) . ': ' . $e->getMessage(), 'no Throwable');
} finally {
    $teardown();
    $api->close();
}

// [WH13]
check('[WH13] no PHP warning or error in any request', array_values(array_filter(array_merge(...array_values($logs ?: [[]])))), []);
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $p);
BackgroundTables::say(judged: $counted, arm: 'WH13');
check('[WH13] nothing of the run is left: every table holds exactly the rows it held (' . \count($before) . ' read on a second connection), and no table of this run is left' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
check('[WH13] no shop row changed and none of the run\'s reached the shop: its webhook, its deliveries, their jobs and notices lived in the run\'s copies', ProcessSeam::untouched(), []);
// What the run's requests wrote as its user in the tables the count leaves out: its lines in Joomla's action log, which
// the teardown and ApiCall::close() remove, and a job it queued, which its copies hold.
$runLeft = static fn (): array => BackgroundTables::rowsOf(db: $oracle, prefix: $p, ids: ['user_id' => [$api->userId], 'created_by' => [$api->userId]]);
check('[WH13] nor in the tables the count leaves out: no line of the run\'s user in Joomla\'s action log, and no single or job it queued in the shop\'s queue', $runLeft(), []);
check('[WH13] a row of each kind the run\'s rows give rise to, left behind, turns this check red: a line of the run\'s user in the action log, a job the run\'s user queued', [
    BackgroundTables::planted(db: $oracle, left: $runLeft,
        rows: ['#__action_logs' => ['message_language_key' => $run, 'message' => '{}', 'log_date' => gmdate('Y-m-d H:i:s'), 'extension' => 'com_alfa', 'user_id' => $api->userId]]),
    BackgroundTables::planted(db: $oracle, left: $runLeft,
        rows: ['#__alfa_tasks' => ['type' => 'single', 'handler' => 'notice', 'state' => 'done', 'owner' => 'com_alfa', 'payload' => '{}', 'run_after' => gmdate('Y-m-d H:i:s'),
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s'), 'created_by' => $api->userId]]),
], [[], []]);

echo "\nwebhooks rest: {$pass} passed, {$fail} failed\n";

exit($fail === 0 ? 0 : 1);

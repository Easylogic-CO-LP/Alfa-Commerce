<?php

/**
 * A WEBHOOK'S REQUESTS AS A RECEIVER GETS THEM: SIGNED, RETRIED, SPLIT ON 413, WAITING AS RETRY-AFTER ASKS.
 *
 * The shop's own client posts to a receiver of the suite's own: PHP's built-in server on 127.0.0.1, at a free port,
 * running receiver.php, which keeps every request as received and answers as the suite plans. The address guard is
 * stood in for by a check that lets only that receiver through (the guard refuses a loopback address, as it must);
 * everything else is the shop's: the delivery, the signature, the client, the settling.
 *
 *   S1   the receiver gets one signed POST whose signature verifies with the webhook's secret, and fails on a body
 *        changed on the way; its headers, and a body of the payload's version with the change by its row id; the
 *        change is sent, keeping what it was sent as and how long the request took;
 *   S2   a 503 is retried on the first backoff step, spread by up to a tenth, the answer kept; tried again, the
 *        receiver is told the same change by the same id and takes it (at least once, deduplicated on the id);
 *   S3   a Retry-After in seconds further than the step is the wait;
 *   S4   a Retry-After given as an HTTP date is the wait;
 *   S5   a receiver that takes two changes at most: 413 sends the same changes again in requests of half as many,
 *        every change is taken in the end, and the batch size stays halved;
 *   S6   a single change answered 413 is given up;
 *   S7   a receiver that does not answer: the change waits for a retry, the reason says no answer.
 *
 * Disposable data only: one webhook consumer of its own, paused but while the suite delivers (so the shop's runner and
 * the shop's changes leave it alone), its delivery rows, the delivery job rows and the notice its changes raise, and a
 * folder of its own in the system's temporary folder for the receiver; every one removed at the end, the receiver
 * stopped, and a census of the tables before and after fails the run on any difference. No order or product of the
 * shop is touched: the subjects are ids past the highest.
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/outbound/receiver-suite.php
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

PHP_SAPI === 'cli' or exit;

define('_JEXEC', 1);
\defined('JDEBUG') or \define('JDEBUG', false);
define('JPATH_BASE', \dirname(__DIR__, 5));

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTPS'] = 'on';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundDelivery;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretVault;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSignature;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Session\Session;
use Joomla\Session\SessionInterface;

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(Session::class, 'session.cli')
    ->alias(SessionInterface::class, 'session.cli');

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

$db = $container->get('DatabaseDriver');
$pass = 0;
$fail = 0;

/**
 * @param string $what What is being asserted, in words.
 * @param mixed  $got  What the code did.
 * @param mixed  $want What it had to do.
 */
$check = static function (string $what, $got, $want) use (&$pass, &$fail): void {
    if ($got === $want) {
        $pass++;
        echo "  ok    {$what}\n";

        return;
    }

    $fail++;
    echo "  FAIL  {$what}\n        got  " . json_encode($got) . "\n        want " . json_encode($want) . "\n";
};

// A port nothing listens on at this moment.
$freePort = static function (): int {
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorText);

    if ($socket === false) {
        throw new RuntimeException('No free local port: ' . $errorText);
    }

    $port = (int) substr(strrchr((string) stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);

    return $port;
};

$tables = [OutboundFeed::CONSUMERS, OutboundFeed::DELIVERIES, Tasks::TABLE, '#__alfa_notifications'];
$census = static function () use ($db, $tables): array {
    $counts = [];

    foreach ($tables as $table) {
        $counts[$table] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table))->loadResult();
    }

    return $counts;
};
$before = $census();

// The receiver: its folder, its port, the server.
$dir = rtrim(sys_get_temp_dir(), '/') . '/alfa-receiver-suite-' . bin2hex(random_bytes(6));
mkdir($dir, 0700);
$port = $freePort();
$server = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/receiver.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $dir . '/server.log', 'a'], 2 => ['file', $dir . '/server.log', 'a']],
    $pipes,
    $dir,
    ['RECEIVER_DIR' => $dir] + getenv(),
);

$listening = false;

for ($try = 0; $try < 50 && !$listening; $try++) {
    $probe = @fsockopen('127.0.0.1', $port, $errorCode, $errorText, 0.2);

    if ($probe !== false) {
        fclose($probe);
        $listening = true;
    } else {
        usleep(100000);
    }
}

$secret = 'receiver suite ' . bin2hex(random_bytes(8));
$address = static fn (int $at): string => 'http://127.0.0.1:' . $at . '/hook';

// The suite's consumer, paused: the shop's runner and the shop's changes leave a paused consumer alone.
$db->setQuery(
    'INSERT INTO ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' (' . implode(', ', $db->quoteName(['kind', 'name', 'url', 'secret', 'topics', 'state', 'created', 'modified'])) . ')'
    . ' VALUES (' . $db->quote(OutboundConsumers::KIND_WEBHOOK) . ', ' . $db->quote('Receiver suite ' . bin2hex(random_bytes(3))) . ', ' . $db->quote($address($port))
    . ', ' . $db->quote(WebhookSecretVault::seal(secret: $secret)) . ', ' . $db->quote(OutboundTopics::STOCK) . ', 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
)->execute();
$consumer = (int) $db->insertid();
OutboundFeed::forget();

$product = (int) $db->setQuery('SELECT COALESCE(MAX(id), 0) FROM ' . $db->quoteName('#__alfa_items'))->loadResult() + 2001;

$row = static function (int $subject) use ($db, $consumer): int {
    $db->setQuery(
        'INSERT INTO ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' (' . implode(', ', $db->quoteName(['consumer_id', 'topic', 'subject_id', 'unit_id', 'payload', 'pending', 'state', 'attempts', 'created'])) . ')'
        . ' VALUES (' . $consumer . ', ' . $db->quote(OutboundTopics::STOCK) . ', ' . $subject . ', 0, ' . $db->quote('') . ', 1, ' . $db->quote(OutboundDelivery::STATE_PENDING) . ', 0, UTC_TIMESTAMP(6))',
    )->execute();

    return (int) $db->insertid();
};
$read = static fn (int $id): ?array => $db->setQuery(
    $db->getQuery(true)->select('*')->from($db->quoteName(OutboundFeed::DELIVERIES))->where($db->quoteName('id') . ' = ' . $id),
)->loadAssoc() ?: null;
$waitOf = static fn (int $id): int => (int) $db->setQuery(
    'SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(6), ' . $db->quoteName('next_attempt_at') . ') FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE ' . $db->quoteName('id') . ' = ' . $id,
)->loadResult();
$consumerSet = static function (string $column, int|string $value) use ($db, $consumer): void {
    $db->setQuery(
        $db->getQuery(true)->update($db->quoteName(OutboundFeed::CONSUMERS))->set($db->quoteName($column) . ' = ' . (\is_int($value) ? $value : $db->quote($value)))->where($db->quoteName('id') . ' = ' . $consumer),
    )->execute();
};
// Each arm delivers the rows it writes: what still waits from the arms before is set aside.
$setAside = static function () use ($db, $consumer): void {
    $db->setQuery(
        'UPDATE ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_DISCARDED) . ', ' . $db->quoteName('pending') . ' = NULL, '
        . $db->quoteName('dead_at') . ' = UTC_TIMESTAMP(6) WHERE ' . $db->quoteName('consumer_id') . ' = ' . $consumer . ' AND ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_PENDING),
    )->execute();
};
// One batch to the receiver, through the shop's client; the consumer delivers only for it.
$deliver = static function (int $at) use ($consumer, $consumerSet): array {
    $consumerSet('state', 1);

    try {
        return (new OutboundDelivery(vet: static fn (string $url): array => ['host' => '127.0.0.1', 'port' => $at, 'ip' => '127.0.0.1']))->run(consumerId: $consumer);
    } finally {
        $consumerSet('state', 0);
    }
};
$plan = static function (array $answers) use ($dir): void {
    file_put_contents($dir . '/plan.json', (string) json_encode($answers));
};
$requests = static function () use ($dir): array {
    $files = glob($dir . '/request-*.json') ?: [];
    usort($files, static fn (string $a, string $b): int => (int) preg_replace('/\D/', '', basename($a)) <=> (int) preg_replace('/\D/', '', basename($b)));

    return array_map(static fn (string $file): array => json_decode((string) file_get_contents($file), true) ?: [], $files);
};
$header = static function (array $request, string $name): string {
    foreach ((array) ($request['headers'] ?? []) as $key => $value) {
        if (strcasecmp((string) $key, $name) === 0) {
            return (string) $value;
        }
    }

    return '';
};
$changesOf = static fn (array $request): array => (array) (json_decode((string) ($request['body'] ?? ''), true)['changes'] ?? []);

try {
    $check('the receiver listens on 127.0.0.1', $listening, true);

    if (!$listening) {
        throw new RuntimeException('The receiver did not start: ' . (string) @file_get_contents($dir . '/server.log'));
    }

    // ── S1: what the receiver gets ──────────────────────────────────────────
    echo "S1 the request as received\n";

    $plan([['status' => 200]]);
    $signed = $row($product);
    $deliver($port);
    $got = $requests();
    $request = $got[0] ?? [];
    $check('S1a the receiver got one POST', [\count($got), $request['method'] ?? ''], [1, 'POST']);
    $check('S1b its signature verifies with the webhook\'s secret', WebhookSignature::verify(secret: $secret, header: $header($request, WebhookSignature::HEADER), body: (string) ($request['body'] ?? ''), now: time()), true);
    $check('S1c a body changed on the way does not verify', WebhookSignature::verify(secret: $secret, header: $header($request, WebhookSignature::HEADER), body: (string) ($request['body'] ?? '') . ' ', now: time()), false);
    $check(
        'S1d it names its content, the shop\'s client and the changes it carries',
        [$header($request, 'Content-Type'), $header($request, 'User-Agent'), $header($request, 'X-Alfa-Delivery')],
        ['application/json', OutboundDelivery::USER_AGENT, $signed . '-' . $signed],
    );
    $body = json_decode((string) ($request['body'] ?? ''), true) ?: [];
    $check('S1e the body has the payload\'s version and the change by its row id', [$body['version'] ?? null, $body['changes'][0]['id'] ?? null, $body['changes'][0]['topic'] ?? null], [OutboundDelivery::PAYLOAD_VERSION, $signed, OutboundTopics::STOCK]);
    $check(
        'S1f the change is sent, keeping what it was sent as and how long the request took',
        [$read($signed)['state'], json_decode((string) $read($signed)['sent_json'], true) === ($body['changes'][0] ?? 'missing'), $read($signed)['last_duration_ms'] !== null],
        [OutboundDelivery::STATE_SENT, true, true],
    );

    // ── S2: retried, at least once ──────────────────────────────────────────
    echo "S2 retried\n";

    $setAside();
    $plan([['status' => 503, 'body' => 'busy']]);
    $retried = $row($product + 1);
    $deliver($port);
    $check('S2a a 503 is retried: one attempt counted, the answer kept', [$read($retried)['state'], (int) $read($retried)['attempts'], $read($retried)['last_error']], [OutboundDelivery::STATE_PENDING, 1, 'HTTP 503: busy']);
    $spread = intdiv(Tasks::BACKOFF_SECONDS[0], 10);
    $check('S2b it waits the first backoff step, spread by up to a tenth', $waitOf($retried) >= Tasks::BACKOFF_SECONDS[0] - $spread - 5 && $waitOf($retried) <= Tasks::BACKOFF_SECONDS[0] + $spread, true);
    OutboundConsumers::retryRow(rowId: $retried);
    $plan([['status' => 200]]);
    $deliver($port);
    $told = array_map(static fn (array $request): int => (int) ($changesOf($request)[0]['id'] ?? 0), \array_slice($requests(), -2));
    $check('S2c tried again, the receiver is told the same change by the same id, and takes it', [$told, $read($retried)['state']], [[$retried, $retried], OutboundDelivery::STATE_SENT]);

    // ── S3 and S4: Retry-After ──────────────────────────────────────────────
    echo "S3 Retry-After in seconds\n";

    $setAside();
    $plan([['status' => 503, 'headers' => ['Retry-After' => '120']]]);
    $seconds = $row($product + 2);
    $deliver($port);
    $check('S3 a Retry-After in seconds further than the backoff step is the wait', $waitOf($seconds) >= 115 && $waitOf($seconds) <= 120, true);

    echo "S4 Retry-After as a date\n";

    $setAside();
    $plan([['status' => 429, 'headers' => ['Retry-After' => gmdate('D, d M Y H:i:s', time() + 900) . ' GMT']]]);
    $dated = $row($product + 3);
    $deliver($port);
    $check('S4 a Retry-After as an HTTP date is the wait', $waitOf($dated) >= 890 && $waitOf($dated) <= 900, true);

    // ── S5 and S6: 413 ──────────────────────────────────────────────────────
    echo "S5 a receiver that takes two changes at most\n";

    $setAside();
    $four = [$row($product + 10), $row($product + 11), $row($product + 12), $row($product + 13)];
    $plan([['maxChanges' => 2], ['maxChanges' => 2], ['maxChanges' => 2]]);
    $seen = \count($requests());
    $deliver($port);
    $deliver($port);
    $deliver($port);
    $check('S5a 413 sends the same changes again in requests of half as many', array_map(static fn (array $request): int => \count($changesOf($request)), \array_slice($requests(), $seen)), [4, 2, 2]);
    $check(
        'S5b every change is taken in the end, and the batch size stays halved',
        [array_map(static fn (int $id): string => (string) $read($id)['state'], $four), (int) OutboundConsumers::find(id: $consumer)->batch_size],
        [array_fill(0, 4, OutboundDelivery::STATE_SENT), 2],
    );

    echo "S6 a single change too large\n";

    $setAside();
    $consumerSet('batch_size', 1);
    $alone = $row($product + 14);
    $plan([['maxChanges' => 0]]);
    $deliver($port);
    $check('S6 a single change answered 413 is given up', [$read($alone)['state'], str_starts_with((string) $read($alone)['last_error'], 'HTTP 413')], [OutboundDelivery::STATE_DEAD, true]);
    $consumerSet('batch_size', OutboundDelivery::BATCH);

    // ── S7: no answer ───────────────────────────────────────────────────────
    echo "S7 no answer\n";

    $setAside();
    $closed = $freePort();
    $consumerSet('url', $address($closed));
    $unanswered = $row($product + 15);
    $deliver($closed);
    $check(
        'S7 a receiver that does not answer: the change waits for a retry, the reason says no answer',
        [$read($unanswered)['state'], (int) $read($unanswered)['attempts'], str_starts_with((string) $read($unanswered)['last_error'], 'No answer')],
        [OutboundDelivery::STATE_PENDING, 1, true],
    );
    $consumerSet('url', $address($port));
} catch (Throwable $e) {
    // A stop is a failure of the run, said, and the suite still cleans up after itself.
    $fail++;
    echo '  FAIL  the suite stopped: ' . $e::class . ': ' . $e->getMessage() . "\n";
} finally {
    // Only what the suite made goes: its rows, its consumer, the delivery jobs its changes owed, the notice its changes
    // given up raised, and the receiver with its folder.
    $db->setQuery('DELETE FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE ' . $db->quoteName('consumer_id') . ' = ' . $consumer)->execute();
    $db->setQuery('DELETE FROM ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' WHERE ' . $db->quoteName('id') . ' = ' . $consumer)->execute();
    $db->setQuery('DELETE FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE ' . $db->quoteName('scope_key') . ' = ' . $db->quote('outbound.deliver:' . $consumer))->execute();
    $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_notifications') . ' WHERE ' . $db->quoteName('dedup_key') . ' = ' . $db->quote(OutboundConsumers::NOTICE . $consumer))->execute();
    OutboundFeed::forget();

    if (\is_resource($server)) {
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }

        proc_terminate($server);
        proc_close($server);
    }

    foreach (glob($dir . '/*') ?: [] as $file) {
        unlink($file);
    }

    rmdir($dir);
}

echo "census\n";
$check('every table counted is as it was', $census(), $before);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

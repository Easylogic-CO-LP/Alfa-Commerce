<?php

/**
 * A WEBHOOK'S REQUESTS AS A RECEIVER GETS THEM: SIGNED, RETRIED, SPLIT ON 413, WAITING AS RETRY-AFTER ASKS, SIGNED
 * TWICE WHILE A SECRET IS REPLACED, NEVER THROUGH A PROXY, NEVER TO A REDIRECT.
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
 *   S7   a receiver that does not answer: the change waits for a retry, the reason says no answer;
 *   S8   a secret replaced: for the overlap the header carries a v1 made with each secret, the new one first, so a
 *        receiver on either takes the request; once it has ended, one v1, and the retention pass forgets the
 *        previous secret; a secret made with no overlap keeps none; a secret replaced with the old one stopped at once
 *        (it may have leaked) is signed alone from the very next request, the old one and any still signing from before
 *        verifying no more; a replaced secret stopped before its overlap ends signs no more, and stopping it again
 *        finds nothing to stop; a planned change keeps no old secret the site can no longer open;
 *   S9   the address guard refuses every IPv6 form that carries an IPv4 address (NAT64 64:ff9b::/96 and 64:ff9b:1::/48,
 *        IPv4-translated, IPv4-mapped, 6to4, Teredo), and lets a public IPv6 address through. Of the addresses a name
 *        has (the lists are given, no resolver is asked), one of 64:ff9b::/96 that stands for an IPv4 address the name
 *        has too is left out, and the connection goes to that IPv4 address; one that stands for another IPv4 address,
 *        the local 64:ff9b:1::/48, every other form and a name with a private IPv4 address stay refused;
 *   S10  a proxy the environment names (http_proxy, HTTPS_PROXY, ALL_PROXY) is not used: the request goes straight to
 *        the address;
 *   S11  a 301 is not followed (one request, none to its Location) and not retried: the change stays due with no
 *        attempt counted, the webhook is marked with the status and the Location, a notice names them, nothing is sent
 *        and the runner owes it nothing while the fault stands; a save clears it and the change goes; a test the address
 *        takes clears it too; a test answered 302 says where it pointed.
 *
 * The suite runs whole on tables of its own (harness IsolatedRun, word zrcv): the shop's configuration with its rows,
 * the receivers, the deliveries, the task queue and the bells empty, under the run's prefix, its runner's gates shut.
 * The suite's consumer, its delivery rows, the delivery jobs and the notices its changes raise are the run's: the shop's
 * runner never sees them, and the shop's own changes meanwhile are never written for the suite's consumer. The receiver
 * keeps a folder of its own in the system's temporary folder, removed at the end with the receiver stopped; it is no
 * Joomla process and reaches no database. At the end every table of the shop holds the rows it held, read on a
 * connection of its own under the site's prefix, and no statement of the run named one (IsolatedRun::refused()). The
 * subjects are ids past the highest product's.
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

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundAddressGuard;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundAddressRefused;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundDelivery;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretVault;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSignature;
use Alfa\Component\Alfa\Administrator\Service\Task\DueRead;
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

// The run, before anything reads the database: the shop's configuration under a prefix of its own with its rows, the
// runner's queue, its deliveries, its receivers and its bells empty, people's and orders' data empty, Joomla's other
// tables empty (harness IsolatedRun). The shop's tables are read once more, on a connection of their own under the
// site's prefix, at the end.
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/IsolatedRun.php';
require_once JPATH_ADMINISTRATOR . '/components/com_alfa/tests/harness/BackgroundTables.php';
$isolated = IsolatedRun::start(docroot: JPATH_ROOT, installed: true, word: 'zrcv', settings: []);
$isolated->heldOrders();
$isolated->siteTables();
$sitePrefix = (string) IsolatedRun::site();

$app = $container->get(AdministratorApplication::class);
Factory::$application = $app;
$app->loadLanguage();
$app->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
$app->createExtensionNamespaceMap();

$db = $container->get('DatabaseDriver');
$oracle = BackgroundTables::second();
$census = static fn (): array => BackgroundTables::census(db: $oracle, prefix: $sitePrefix);
$before = $census();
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

// The suite's consumer, of the stock changes, at the receiver.
$made = (object) [
    'kind' => OutboundConsumers::KIND_WEBHOOK, 'name' => 'Receiver suite ' . bin2hex(random_bytes(3)), 'url' => $address($port),
    'secret' => WebhookSecretVault::seal(secret: $secret), 'topics' => OutboundTopics::STOCK, 'state' => 1,
    'created' => gmdate('Y-m-d H:i:s'), 'modified' => gmdate('Y-m-d H:i:s'),
];
$db->insertObject(OutboundFeed::CONSUMERS, $made, 'id');
$consumer = (int) $made->id;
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
// One batch to the receiver, through the shop's client.
$deliver = static fn (int $at): array => (new OutboundDelivery(vet: static fn (string $url): array => ['host' => '127.0.0.1', 'port' => $at, 'ip' => '127.0.0.1']))->run(consumerId: $consumer);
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

    // ── S8: a secret replaced ───────────────────────────────────────────────
    echo "S8 a secret replaced\n";

    $setAside();
    $signatureOf = static fn (): string => $header($requests()[\count($requests()) - 1] ?? [], WebhookSignature::HEADER);
    $bodyOf = static fn (): string => (string) ($requests()[\count($requests()) - 1]['body'] ?? '');
    $replacement = 'receiver suite new ' . bin2hex(random_bytes(8));
    OutboundConsumers::replaceSecret(id: $consumer, kept: WebhookSecretVault::seal(secret: $replacement), overlap: true);
    $plan([['status' => 200]]);
    $rotated = $row($product + 20);
    $deliver($port);
    $signature = $signatureOf();
    $body = $bodyOf();
    $check(
        'S8a during the overlap the header carries a v1 made with each secret, so a receiver on either takes the request',
        [substr_count($signature, 'v1='), WebhookSignature::verify(secret: $replacement, header: $signature, body: $body, now: time()), WebhookSignature::verify(secret: $secret, header: $signature, body: $body, now: time()), $read($rotated)['state']],
        [2, true, true, OutboundDelivery::STATE_SENT],
    );
    $moment = (int) substr(explode(',', $signature)[0], 2);
    $check('S8b the new secret signs first', explode(',', $signature)[1] ?? '', 'v1=' . hash_hmac('sha256', $moment . '.' . $body, $replacement));

    $db->setQuery('UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('previous_until') . ' = UTC_TIMESTAMP(6) - INTERVAL 1 SECOND WHERE ' . $db->quoteName('id') . ' = ' . $consumer)->execute();
    $plan([['status' => 200]]);
    $row($product + 21);
    $deliver($port);
    $signature = $signatureOf();
    $body = $bodyOf();
    $check(
        'S8c once the overlap has ended, one v1, made with the new secret: the previous one verifies no more',
        [substr_count($signature, 'v1='), WebhookSignature::verify(secret: $replacement, header: $signature, body: $body, now: time()), WebhookSignature::verify(secret: $secret, header: $signature, body: $body, now: time())],
        [1, true, false],
    );
    // The retention pass's own statement: it touches only previous secrets whose overlap has ended, which sign nothing.
    OutboundConsumers::forgetPreviousSecrets();
    $kept = OutboundConsumers::find(id: $consumer);
    $check('S8d the retention pass forgets the previous secret once its overlap has ended', [(string) $kept->previous_secret, $kept->previous_until], ['', null]);
    OutboundConsumers::replaceSecret(id: $consumer, kept: WebhookSecretVault::seal(secret: $secret), overlap: false);
    $kept = OutboundConsumers::find(id: $consumer);
    $check('S8e a secret kept with no overlap keeps no previous one', [(string) $kept->previous_secret, $kept->previous_until, WebhookSecretVault::open(kept: (string) $kept->secret)], ['', null, $secret]);

    // A planned change, then the same secret replaced again because it may have leaked: the leak's choice stops at once
    // the secret it replaces and the one still signing from the planned change.
    $planned = 'receiver suite planned ' . bin2hex(random_bytes(8));
    $leaked = 'receiver suite after a leak ' . bin2hex(random_bytes(8));
    OutboundConsumers::replaceSecret(id: $consumer, kept: WebhookSecretVault::seal(secret: $planned), overlap: true);
    OutboundConsumers::replaceSecret(id: $consumer, kept: WebhookSecretVault::seal(secret: $leaked), overlap: false);
    $plan([['status' => 200]]);
    $row($product + 22);
    $deliver($port);
    $signature = $signatureOf();
    $body = $bodyOf();
    $check(
        'S8f a secret replaced with the old one stopped now is signed alone from the next request: neither the old one nor the one before verifies',
        [substr_count($signature, 'v1='), WebhookSignature::verify(secret: $leaked, header: $signature, body: $body, now: time()), WebhookSignature::verify(secret: $planned, header: $signature, body: $body, now: time()), WebhookSignature::verify(secret: $secret, header: $signature, body: $body, now: time())],
        [1, true, false, false],
    );

    // A planned change whose old secret is stopped before its overlap ends.
    $next = 'receiver suite next ' . bin2hex(random_bytes(8));
    OutboundConsumers::replaceSecret(id: $consumer, kept: WebhookSecretVault::seal(secret: $next), overlap: true);
    $stopped = OutboundConsumers::endOverlap(id: $consumer);
    $plan([['status' => 200]]);
    $row($product + 23);
    $deliver($port);
    $signature = $signatureOf();
    $body = $bodyOf();
    $check(
        'S8g an old secret stopped before its overlap ends signs no more from the next request, and stopping it again finds nothing',
        [$stopped, substr_count($signature, 'v1='), WebhookSignature::verify(secret: $next, header: $signature, body: $body, now: time()), WebhookSignature::verify(secret: $leaked, header: $signature, body: $body, now: time()), OutboundConsumers::endOverlap(id: $consumer)],
        [true, 1, true, false, false],
    );

    // An old secret the site can no longer open (its own secret changed since) could not sign: a planned change does not
    // keep it, so it stops no request of the overlap. The secret the suite began with is the webhook's again after it.
    $siteSecret = (string) $app->get('secret');
    $app->set('secret', 'another site ' . bin2hex(random_bytes(4)));

    try {
        $foreign = WebhookSecretVault::seal(secret: 'sealed under another site secret');
    } finally {
        $app->set('secret', $siteSecret);
    }

    $consumerSet('secret', $foreign);
    $keptOld = OutboundConsumers::replaceSecret(id: $consumer, kept: WebhookSecretVault::seal(secret: $secret), overlap: true);
    $kept = OutboundConsumers::find(id: $consumer);
    $check('S8h a planned change keeps no old secret the site can no longer open', [$keptOld, (string) $kept->previous_secret, $kept->previous_until], [false, '', null]);

    // ── S9: the address guard and the IPv6 forms that carry an IPv4 address ─
    echo "S9 IPv6 forms that carry an IPv4 address\n";

    $judged = static function (string $url): string {
        try {
            OutboundAddressGuard::vet(url: $url);

            return 'allowed';
        } catch (OutboundAddressRefused $e) {
            return $e->reason;
        }
    };
    $check(
        'S9 NAT64 (well-known and local), IPv4-translated, IPv4-mapped, 6to4 and Teredo are refused; a public IPv6 address is not',
        array_map($judged, [
            'https://[64:ff9b::7f00:1]/hook', 'https://[64:ff9b::808:808]/hook', 'https://[64:ff9b:1::808:808]/hook', 'https://[::ffff:0:7f00:1]/hook',
            'https://[::ffff:127.0.0.1]/hook', 'https://[2002:7f00:1::]/hook', 'https://[2001:0:4136:e378:8000:63bf:80ff:fffe]/hook', 'https://[2606:4700:4700::1111]/hook',
        ]),
        [...array_fill(0, 7, OutboundAddressRefused::NOT_PUBLIC), 'allowed'],
    );
    $check('S9b the translation of an IPv4 address the name has is left out, wherever it stands and however it is written: what is connected to is the IPv4 address, or a public IPv6 address of the name', [
        OutboundAddressGuard::judged(addresses: ['93.184.215.14', '64:ff9b::5db8:d70e']), OutboundAddressGuard::judged(addresses: ['64:ff9b::5db8:d70e', '93.184.215.14']),
        OutboundAddressGuard::judged(addresses: ['64:FF9B:0:0:0:0:93.184.215.14', '93.184.215.14']),
        OutboundAddressGuard::judged(addresses: ['64:ff9b::808:808', '93.184.215.14', '64:ff9b::5db8:d70e', '8.8.8.8']),
        OutboundAddressGuard::judged(addresses: ['2606:4700:4700::1111', '64:ff9b::101:101', '1.1.1.1']),
    ], [['93.184.215.14'], ['93.184.215.14'], ['93.184.215.14'], ['93.184.215.14', '8.8.8.8'], ['2606:4700:4700::1111', '1.1.1.1']]);
    $check('S9c every other list stays refused', array_keys(array_filter(array_map(static fn (array $addresses): array => OutboundAddressGuard::judged(addresses: $addresses), [
        'the translation alone' => ['64:ff9b::5db8:d70e'],
        'of an IPv4 address the name does not have' => ['93.184.215.14', '64:ff9b::808:808'],
        'of a private one the name does not have' => ['93.184.215.14', '64:ff9b::5db8:d70e', '64:ff9b::a00:5'],
        'of a private one the name has' => ['10.0.0.5', '64:ff9b::a00:5'],
        'of the loopback the name has' => ['64:ff9b::7f00:1', '127.0.0.1'],
        'a private one beside a public one and its translation' => ['93.184.215.14', '64:ff9b::5db8:d70e', '10.0.0.5'],
        'a cloud\'s metadata address beside them' => ['93.184.215.14', '64:ff9b::5db8:d70e', '169.254.169.254'],
        'a private IPv6 address beside them' => ['93.184.215.14', '64:ff9b::5db8:d70e', 'fd00::1'],
        'the local prefix' => ['93.184.215.14', '64:ff9b:1::5db8:d70e'],
        'IPv4-mapped' => ['93.184.215.14', '::ffff:93.184.215.14'],
        'IPv4-compatible' => ['93.184.215.14', '::93.184.215.14'],
        'IPv4-translated' => ['93.184.215.14', '::ffff:0:5db8:d70e'],
        '6to4' => ['93.184.215.14', '2002:5db8:d70e::'],
        'Teredo' => ['93.184.215.14', '2001:0:5db8:d70e::'],
        'no address' => [],
    ]))), []);
    $check('S9d and a public list is allowed whole', OutboundAddressGuard::judged(addresses: ['93.184.215.14', '2606:4700:4700::1111']), ['93.184.215.14', '2606:4700:4700::1111']);

    // ── S10: no proxy from the environment ──────────────────────────────────
    echo "S10 no proxy from the environment\n";

    $setAside();
    $proxy = 'http://127.0.0.1:' . $freePort();
    $names = ['http_proxy', 'HTTPS_PROXY', 'ALL_PROXY'];
    $environment = array_combine($names, array_map(static fn (string $name): string|false => getenv($name), $names));
    $plan([['status' => 200]]);
    $straight = $row($product + 30);

    try {
        foreach ($names as $name) {
            putenv($name . '=' . $proxy);
        }

        $deliver($port);
    } finally {
        foreach ($environment as $name => $value) {
            putenv($value === false ? $name : $name . '=' . $value);
        }
    }

    $check('S10 with a proxy named in the environment (one that does not answer), the request goes straight to the address and is taken', $read($straight)['state'], OutboundDelivery::STATE_SENT);

    // ── S11: a redirect is the webhook's setup fault ───────────────────────
    echo "S11 a redirect\n";

    $setAside();
    $moved = 'http://127.0.0.1:' . $port . '/moved';
    $owed = static fn (): int => (int) $db->setQuery(
        'SELECT COUNT(*) FROM ' . $db->quoteName(DueRead::OUTBOUND_DELIVERIES, 'd') . ' WHERE ' . $db->quoteName('d.consumer_id') . ' = ' . $consumer . ' AND ' . DueRead::outboundOwedWhere(db: $db),
    )->loadResult();
    $plan([['status' => 301, 'headers' => ['Location' => $moved]], ['status' => 200]]);
    $seen = \count($requests());
    $redirected = $row($product + 40);
    $deliver($port);
    $after = \array_slice($requests(), $seen);
    $check('S11a a 301 is not followed: one request, none to its Location', [\count($after), array_column($after, 'uri')], [1, ['/hook']]);
    $check(
        'S11b the change stays due, no attempt counted, the answer and its Location kept',
        [$read($redirected)['state'], (int) $read($redirected)['attempts'], $read($redirected)['next_attempt_at'], $read($redirected)['last_error']],
        [OutboundDelivery::STATE_PENDING, 0, null, 'HTTP 301 to ' . $moved],
    );
    $faulted = OutboundConsumers::find(id: $consumer);
    $check('S11c the webhook is marked with the status and the Location, and a notice names them', [(int) $faulted->fault_status, (string) $faulted->fault_location, NotificationHelper::isOpen(dedupKey: OutboundConsumers::FAULT_NOTICE . $consumer)], [301, $moved, true]);
    $result = $deliver($port);
    $check('S11d while the fault stands nothing is sent, and the runner owes the webhook nothing', [\count($requests()) - $seen, $result['units'], $owed()], [1, 0, 0]);
    OutboundConsumers::clearFault(id: $consumer);
    $check('S11e saved, the fault and its notice are cleared, and the runner owes the change again', [OutboundConsumers::find(id: $consumer)->fault_status, NotificationHelper::isOpen(dedupKey: OutboundConsumers::FAULT_NOTICE . $consumer), $owed()], [null, false, 1]);
    $deliver($port);
    $check('S11f the waiting change goes at the next delivery', $read($redirected)['state'], OutboundDelivery::STATE_SENT);

    $test = static fn (): array => OutboundConsumers::sendTest(id: $consumer, delivery: new OutboundDelivery(vet: static fn (string $url): array => ['host' => '127.0.0.1', 'port' => $port, 'ip' => '127.0.0.1']));
    OutboundConsumers::noteFault(id: $consumer, status: 302, location: $moved);
    $plan([['status' => 302, 'headers' => ['Location' => $moved]], ['status' => 200]]);
    $pointed = $test();
    $taken = $test();
    $check('S11g a test answered 302 says where it pointed and leaves the fault; a test the address takes clears it', [$pointed, $taken['ok'], OutboundConsumers::find(id: $consumer)->fault_status], [['ok' => false, 'result' => 'HTTP 302 to ' . $moved], true, null]);
} catch (Throwable $e) {
    // A stop is a failure of the run, said, and the suite still cleans up after itself.
    $fail++;
    echo '  FAIL  the suite stopped: ' . $e::class . ': ' . $e->getMessage() . "\n";
} finally {
    // The receiver stops and its folder goes; what the suite wrote lived in this process's copies.
    if (\is_resource($server)) {
        foreach ($pipes as $pipe) {
            fclose($pipe);
        }

        proc_terminate($server);
        proc_close($server);
    }

    ProcessEnd::removeTree($dir);
}

echo "the shop\n";
$counted = BackgroundTables::judge(before: $before, after: $census(), prefix: $sitePrefix);
BackgroundTables::say(judged: $counted, arm: 'the shop');
$check('every table of the shop holds exactly the rows it held (' . \count($before) . ' read on a second connection under the site\'s prefix), and none was made' . $counted['which'], [$counted['moved'], $counted['left']], [[], []]);
$check('no statement of the run named a table outside its prefix: its consumer, its changes, their jobs and its notices were the run\'s', IsolatedRun::refused(), []);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

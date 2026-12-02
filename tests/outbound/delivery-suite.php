<?php

/**
 * THE OUTGOING NOTIFICATIONS TELL EVERY CHANGE ONCE, IN ORDER, AND TIDY AFTER THEMSELVES.
 *
 * What this pins, on the rows, with the webhook's request replaced by a stand in that answers what each arm needs:
 *
 *   D1   a stock change made while its unit's batch is being delivered is told: the batch's row stops standing for
 *        the unit before the values are read, so the change queues a row of its own, and the delivered row is sent;
 *        a retried row stands for its unit again, unless a newer change waits, when it is discarded as overtaken;
 *   D2   a retried order change takes the order's later changes along to the same moment, so none of them is due
 *        while the oldest waits;
 *   D4   a given up order change put back is discarded as overtaken when a later change of the order was delivered
 *        since, and the count says so;
 *   D5   the waiting changes of a topic the consumer drops are discarded with the reason;
 *   D6   order.created tells the status recorded with the change, not the order's status of the moment;
 *   D9   a webhook's 401 and 403 are retried on the backoff, spread by up to a tenth either way (a key being
 *        changed, a passing access problem), the status kept for staff; a 404 is given up at once; a 401 met on the
 *        last retry is given up, the cap unchanged;
 *   D10  the body leads with the payload's version, then the shop, the moment and the changes;
 *   D11  a change handed over keeps the moment, how long it took and its own part of the body; the consumer keeps how
 *        long its last attempt took;
 *   D12  a request carries at most the webhook's batch size, the change left going with the next request;
 *   D13  a body at its bound carries the changes that fit (one at least); the change past it waits due at once,
 *        standing for its unit, with no attempt counted or kept;
 *   D14  a 413 leaves the batch due at once with no attempt counted and halves the webhook's batch size, again on the
 *        next 413, and a single change answered 413 is given up;
 *   D15  a Retry-After given as an HTTP date further than the step is the wait; the three date forms, seconds, a date
 *        passed and a value that is neither are read as such;
 *   D8   the retention pass removes settled rows past their keeping of a paused consumer too (inside a transaction
 *        rolled back: the pass is the shop's, and the shop's own rows past their keeping are left to it);
 *   R1   one change given up, tried again from its row, is put back: pending, its attempts reset, due now;
 *   R2   one given up whose unit waits again is discarded as overtaken instead, the reason kept;
 *   R3   one given up whose unit has an older change given up that is not tried again is put back all the same;
 *   R4   one waiting out its backoff is made due now, its attempts kept, with the order's later change that waited with
 *        it; one sent is left as it is, and one that does not exist is said gone;
 *   V1   a webhook's secret is kept sealed, never as made, and opens to what was sealed; the signature a request
 *        carries is made with the secret opened, which the receiver verifies;
 *   V2   a secret kept as made sends nothing: the change waits for a retry with the reason, nothing is posted;
 *   V3   the installation's sealing seals a secret kept as made, once, and a second run seals nothing (inside a
 *        transaction the suite rolls back, so no other webhook's secret is touched);
 *   V4   a secret sealed under another site secret does not open: nothing is posted, the reason says why.
 *
 * Disposable data only: one webhook consumer of its own (a reserved address never posted to), its delivery rows,
 * the delivery job rows its changes owe and the notice its changes given up raise; every one removed at the end, and a
 * census of the tables before and after fails the run on any difference (of the task queue and the bells, which the
 * runner writes meanwhile, the consumer's own rows: harness BackgroundTables). No order or product of the shop is
 * touched: the subjects are ids past the highest.
 *
 * Run from the docroot:
 *
 *   cd <docroot> && php administrator/components/com_alfa/tests/outbound/delivery-suite.php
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
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundValues;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookClient;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSecretVault;
use Alfa\Component\Alfa\Administrator\Service\Outbound\WebhookSignature;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskRetention;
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

$tables = [OutboundFeed::CONSUMERS, OutboundFeed::DELIVERIES];
$consumer = 0;
$census = static function () use ($db, $tables, &$consumer): array {
    $counts = [];

    foreach ($tables as $table) {
        $counts[$table] = (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName($table))->loadResult();
    }

    // Of the task queue and the bells, the suite's consumer's own: they hold the runner's other work too.
    $id = (int) $consumer;
    $counts['the consumer\'s delivery jobs'] = $id <= 0 ? 0 : (int) $db->setQuery(
        'SELECT COUNT(*) FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE ' . $db->quoteName('scope_key') . ' = ' . $db->quote('outbound.deliver:' . $id),
    )->loadResult();
    $counts['the consumer\'s notices'] = $id <= 0 ? 0 : (int) $db->setQuery(
        'SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_notifications') . ' WHERE ' . $db->quoteName('dedup_key') . ' IN (' . $db->quote(OutboundConsumers::NOTICE . $id) . ')',
    )->loadResult();

    return $counts;
};
$before = $census();

// The suite's consumer: a webhook of every topic at an address that is never posted to (the stand in answers).
$db->setQuery(
    'INSERT INTO ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' (' . implode(', ', $db->quoteName(['kind', 'name', 'url', 'secret', 'topics', 'state', 'created', 'modified'])) . ')'
    . ' VALUES (' . $db->quote(OutboundConsumers::KIND_WEBHOOK) . ', ' . $db->quote('Delivery suite ' . bin2hex(random_bytes(3))) . ', ' . $db->quote('https://suite.invalid/hook')
    . ', ' . $db->quote(WebhookSecretVault::seal(secret: 'suite')) . ', ' . $db->quote(implode(',', OutboundTopics::ALL)) . ', 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
)->execute();
$consumer = (int) $db->insertid();
OutboundFeed::forget();

$top = (int) $db->setQuery('SELECT COALESCE(MAX(id), 0) FROM ' . $db->quoteName('#__alfa_items'))->loadResult();
$product = $top + 1001;
$order = (int) $db->setQuery('SELECT COALESCE(MAX(id), 0) FROM ' . $db->quoteName('#__alfa_orders'))->loadResult() + 1001;

$row = static function (string $topic, int $subject, string $state = OutboundDelivery::STATE_PENDING, array $more = []) use ($db, $consumer): int {
    $columns = ['consumer_id' => $consumer, 'topic' => $topic, 'subject_id' => $subject, 'unit_id' => 0, 'payload' => '', 'state' => $state,
        'pending' => $state === OutboundDelivery::STATE_PENDING && \in_array($topic, OutboundTopics::MERGED, true) ? 1 : null, 'attempts' => 0] + $more;
    $values = [];

    foreach ($columns as $column => $value) {
        $values[] = $value === null ? 'NULL' : (\is_int($value) ? (string) $value : (str_starts_with((string) $value, 'UTC_TIMESTAMP') ? $value : $db->quote((string) $value)));
    }

    $db->setQuery(
        'INSERT INTO ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' (' . implode(', ', $db->quoteName(array_keys($columns))) . ', ' . $db->quoteName('created') . ')'
        . ' VALUES (' . implode(', ', $values) . ', UTC_TIMESTAMP(6))',
    )->execute();

    return (int) $db->insertid();
};
$read = static fn (int $id): ?array => $db->setQuery(
    $db->getQuery(true)->select('*')->from($db->quoteName(OutboundFeed::DELIVERIES))->where($db->quoteName('id') . ' = ' . $id),
)->loadAssoc() ?: null;
$deliver = static function (callable $answer) use ($consumer): array {
    $delivery = new OutboundDelivery(
        vet: static fn (string $url): array => ['host' => 'suite.invalid', 'port' => 443, 'ip' => '192.0.2.1'],
        post: static fn (string $url, array $vetted, string $body, array $headers): array => $answer($body),
    );

    return $delivery->run(consumerId: $consumer);
};
$ok = static fn (string $body): array => ['status' => 200, 'body' => '', 'error' => '', 'retryAfter' => null];
$down = static fn (string $body): array => ['status' => 503, 'body' => '', 'error' => '', 'retryAfter' => null];

try {
    // ── D1: a change during the delivery ────────────────────────────────────
    echo "D1 a change made while the batch is delivered\n";

    $stock = $row(OutboundTopics::STOCK, $product);
    $during = 0;
    $result = $deliver(static function (string $body) use ($db, $product, $ok, &$during): array {
        // The stock changes again while the request is out: recorded as every change is.
        OutboundFeed::record(db: $db, topic: OutboundTopics::STOCK, subjectId: $product);
        $during = (int) $db->setQuery(
            'SELECT COUNT(*) FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE ' . $db->quoteName('subject_id') . ' = ' . $product . ' AND ' . $db->quoteName('pending') . ' = 1',
        )->loadResult();

        return $ok($body);
    });
    $check('D1a the batch was delivered', $result['units'], 1);
    $check('D1b the change made during the request queued a row of its own', $during, 1);
    $check('D1c the delivered row is sent, no longer standing for the unit', [$read($stock)['state'], $read($stock)['pending']], [OutboundDelivery::STATE_SENT, null]);
    $later = $db->setQuery(
        'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE ' . $db->quoteName('consumer_id') . ' = ' . $consumer
        . ' AND ' . $db->quoteName('subject_id') . ' = ' . $product . ' AND ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_PENDING),
    )->loadColumn();
    $check('D1d the newer change waits to be told', \count($later), 1);

    $deliver($down);
    $check('D1e a retried row stands for its unit again', [$read((int) $later[0])['state'], (int) $read((int) $later[0])['pending']], [OutboundDelivery::STATE_PENDING, 1]);
    OutboundFeed::record(db: $db, topic: OutboundTopics::PRICE, subjectId: $product);
    $price = (int) $db->setQuery(
        'SELECT ' . $db->quoteName('id') . ' FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE ' . $db->quoteName('consumer_id') . ' = ' . $consumer
        . ' AND ' . $db->quoteName('topic') . ' = ' . $db->quote(OutboundTopics::PRICE) . ' AND ' . $db->quoteName('subject_id') . ' = ' . $product,
    )->loadResult();
    $deliver(static function (string $body) use ($db, $product, $down): array {
        OutboundFeed::record(db: $db, topic: OutboundTopics::PRICE, subjectId: $product);

        return $down($body);
    });
    $check('D1f a retried row whose unit has a newer waiting change is discarded as overtaken', [$read($price)['state'], $read($price)['last_error']], [OutboundDelivery::STATE_DISCARDED, 'COM_ALFA_OUTBOUND_REASON_OVERTAKEN']);

    // ── D2: an order's later changes wait with the oldest ───────────────────
    echo "D2 an order's changes wait together\n";

    $db->setQuery(
        'UPDATE ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_DISCARDED) . ', ' . $db->quoteName('pending') . ' = NULL, '
        . $db->quoteName('dead_at') . ' = UTC_TIMESTAMP(6) WHERE ' . $db->quoteName('consumer_id') . ' = ' . $consumer . ' AND ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_PENDING),
    )->execute();
    $first = $row(OutboundTopics::ORDER_CREATED, $order, more: ['payload' => '3']);
    $second = $row(OutboundTopics::ORDER_STATUS, $order, more: ['payload' => '3:4']);
    $deliver($down);
    $check('D2a the oldest change waits out its backoff', $read($first)['next_attempt_at'] !== null && (int) $read($first)['attempts'] === 1, true);
    $check('D2b the later change waits to the same moment', $read($second)['next_attempt_at'], $read($first)['next_attempt_at']);
    $check('D2c nothing of the order is due now', $deliver($ok)['units'], 0);

    // ── D4: a put back order change overtaken ───────────────────────────────
    echo "D4 put back\n";

    $db->setQuery('UPDATE ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_DEAD) . ', ' . $db->quoteName('dead_at') . ' = UTC_TIMESTAMP(6) WHERE ' . $db->quoteName('id') . ' = ' . $first)->execute();
    $db->setQuery('UPDATE ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_SENT) . ', ' . $db->quoteName('sent_at') . ' = UTC_TIMESTAMP(6), ' . $db->quoteName('next_attempt_at') . ' = NULL WHERE ' . $db->quoteName('id') . ' = ' . $second)->execute();
    $put = OutboundConsumers::retryDead(id: $consumer);
    $check('D4a the overtaken order change is discarded, not put back, and counted', [$put['back'], $put['overtaken'], $read($first)['state']], [0, 1, OutboundDelivery::STATE_DISCARDED]);

    // ── D5: a topic dropped ─────────────────────────────────────────────────
    echo "D5 a topic dropped\n";

    $dispute = $row(OutboundTopics::ORDER_DISPUTE, $order);
    $kept = $row(OutboundTopics::STOCK, $product + 1);
    $check('D5a the waiting changes of the dropped topic are discarded with the reason', [OutboundConsumers::discardTopics(id: $consumer, topics: [OutboundTopics::ORDER_DISPUTE]), $read($dispute)['state'], $read($dispute)['last_error']], [1, OutboundDelivery::STATE_DISCARDED, 'COM_ALFA_OUTBOUND_REASON_TOPIC_DROPPED']);
    $check('D5b the other topics\' changes still wait', $read($kept)['state'], OutboundDelivery::STATE_PENDING);

    // ── D6: the opening status ──────────────────────────────────────────────
    echo "D6 order.created\n";

    $values = OutboundValues::for(rows: [(object) ['id' => 1, 'topic' => OutboundTopics::ORDER_CREATED, 'subject_id' => $order, 'unit_id' => 0, 'payload' => '3', 'created' => gmdate('Y-m-d H:i:s')]]);
    $check('D6a the status told is the one recorded with the change', $values[1]['status_id'] ?? null, 3);
    $values = OutboundValues::for(rows: [(object) ['id' => 2, 'topic' => OutboundTopics::ORDER_CREATED, 'subject_id' => $order, 'unit_id' => 0, 'payload' => '', 'created' => gmdate('Y-m-d H:i:s')]]);
    $check('D6b a row recorded without it tells status_id null, the field present', [\array_key_exists('status_id', $values[2] ?? []), \array_key_exists('status_id', $values[2] ?? []) ? $values[2]['status_id'] : 'missing'], [true, null]);

    // ── D9: the answers retried and the answers given up ────────────────────
    echo "D9 the answers retried and given up\n";

    // Each step delivers the one row it writes: what still waits from the arms above is set aside first.
    $setAside = static function () use ($db, $consumer): void {
        $db->setQuery(
            'UPDATE ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_DISCARDED) . ', ' . $db->quoteName('pending') . ' = NULL, '
            . $db->quoteName('dead_at') . ' = UTC_TIMESTAMP(6) WHERE ' . $db->quoteName('consumer_id') . ' = ' . $consumer . ' AND ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_PENDING),
        )->execute();
    };
    $answer = static fn (int $status): \Closure => static fn (string $body): array => ['status' => $status, 'body' => 'suite', 'error' => '', 'retryAfter' => null];
    $waitOf = static fn (int $id): int => (int) $db->setQuery(
        'SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(6), ' . $db->quoteName('next_attempt_at') . ') FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE ' . $db->quoteName('id') . ' = ' . $id,
    )->loadResult();

    foreach ([401, 403] as $offset => $status) {
        $setAside();
        $refused = $row(OutboundTopics::STOCK, $product + 10 + $offset);
        $deliver($answer($status));
        $check("D9a a {$status} is retried: the change waits with one attempt counted", [$read($refused)['state'], (int) $read($refused)['attempts']], [OutboundDelivery::STATE_PENDING, 1]);
        $spread = intdiv(Tasks::BACKOFF_SECONDS[0], 10);
        $check('D9b its next try waits the first backoff step, spread by up to a tenth', $waitOf($refused) >= Tasks::BACKOFF_SECONDS[0] - $spread - 5 && $waitOf($refused) <= Tasks::BACKOFF_SECONDS[0] + $spread, true);
        $check("D9c the {$status} and the start of the answer are kept for staff", $read($refused)['last_error'], 'HTTP ' . $status . ': suite');
    }

    $setAside();
    $wrong = $row(OutboundTopics::STOCK, $product + 12);
    $deliver($answer(404));
    $check('D9d a 404 (a wrong address) is given up at once', [$read($wrong)['state'], (int) $read($wrong)['attempts'], $read($wrong)['last_error']], [OutboundDelivery::STATE_DEAD, 1, 'HTTP 404: suite']);

    $setAside();
    $last = $row(OutboundTopics::STOCK, $product + 13);
    $db->setQuery('UPDATE ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET ' . $db->quoteName('attempts') . ' = ' . OutboundDelivery::RETRIES . ' WHERE ' . $db->quoteName('id') . ' = ' . $last)->execute();
    $deliver($answer(401));
    $check('D9e a 401 met on the last retry is given up: the cap is the same for it', [$read($last)['state'], (int) $read($last)['attempts']], [OutboundDelivery::STATE_DEAD, OutboundDelivery::RETRIES + 1]);

    // ── D10 to D15: the body, the batch, the bound, 413 and Retry-After ────
    echo "D10 the body\n";

    $vetted = static fn (string $url): array => ['host' => 'suite.invalid', 'port' => 443, 'ip' => '192.0.2.1'];
    $batchSize = static function (?int $size = null) use ($db, $consumer): int {
        if ($size !== null) {
            $db->setQuery('UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('batch_size') . ' = ' . $size . ' WHERE ' . $db->quoteName('id') . ' = ' . $consumer)->execute();
        }

        return (int) OutboundConsumers::find(id: $consumer)->batch_size;
    };
    $changesIn = static fn (string $body): int => \count(json_decode($body, true)['changes'] ?? []);

    $setAside();
    $enveloped = $row(OutboundTopics::STOCK, $product + 30);
    $body = '';
    $deliver(static function (string $sent) use (&$body, $ok): array {
        $body = $sent;

        return $ok($sent);
    });
    $decoded = json_decode($body, true) ?: [];
    $check('D10a the body leads with its version, then the shop, the moment and the changes', array_keys($decoded), ['version', 'shop', 'sent_at', 'changes']);
    $check('D10b the version is the payload\'s', $decoded['version'] ?? null, OutboundDelivery::PAYLOAD_VERSION);

    echo "D11 what an attempt keeps\n";

    $facts = $read($enveloped);
    $check('D11a the change keeps the moment of its hand-over and how long it took', [$facts['last_attempt_at'] !== null, $facts['last_duration_ms'] !== null && (int) $facts['last_duration_ms'] >= 0], [true, true]);
    $check('D11b it keeps the change as it was told, its own part of the body', json_decode((string) $facts['sent_json'], true), $decoded['changes'][0] ?? 'missing');
    $check('D11c the consumer keeps how long its last attempt took', OutboundConsumers::find(id: $consumer)->last_duration_ms !== null, true);

    echo "D12 the batch size\n";

    $setAside();
    $batchSize(2);
    $third = [$row(OutboundTopics::STOCK, $product + 31), $row(OutboundTopics::STOCK, $product + 32), $row(OutboundTopics::STOCK, $product + 33)][2];
    $counts = [];
    $count = static function (string $sent) use (&$counts, $changesIn, $ok): array {
        $counts[] = $changesIn($sent);

        return $ok($sent);
    };
    $result = $deliver($count);
    $check('D12a a request carries at most the batch size, and more is due', [$counts, $result['more'], $read($third)['state']], [[2], true, OutboundDelivery::STATE_PENDING]);
    $deliver($count);
    $check('D12b the change left goes with the next request', [$counts, $read($third)['state']], [[2, 1], OutboundDelivery::STATE_SENT]);
    $batchSize(OutboundDelivery::BATCH);

    echo "D13 the body's bound\n";

    $setAside();
    $row(OutboundTopics::STOCK, $product + 34);
    $past = $row(OutboundTopics::STOCK, $product + 35);
    $counts = [];
    $result = (new OutboundDelivery(
        vet: $vetted,
        post: static fn (string $url, array $pinned, string $body, array $headers): array => $count($body),
        bodyBytes: 1,
    ))->run(consumerId: $consumer);
    $check('D13a a body at its bound carries the changes that fit, one at least', [$counts, $result['units'], $result['more']], [[1], 1, true]);
    $check(
        'D13b the change past the bound waits due at once, standing for its unit, no attempt counted or kept',
        [$read($past)['state'], (int) $read($past)['pending'], (int) $read($past)['attempts'], $read($past)['next_attempt_at'], $read($past)['last_attempt_at']],
        [OutboundDelivery::STATE_PENDING, 1, 0, null, null],
    );

    echo "D14 413\n";

    $setAside();
    $four = [$row(OutboundTopics::STOCK, $product + 40), $row(OutboundTopics::STOCK, $product + 41), $row(OutboundTopics::STOCK, $product + 42), $row(OutboundTopics::STOCK, $product + 43)];
    $counts = [];
    $tooLarge = static function (string $sent) use (&$counts, $changesIn): array {
        $counts[] = $changesIn($sent);

        return ['status' => 413, 'body' => 'suite', 'error' => '', 'retryAfter' => null];
    };
    $deliver($tooLarge);
    $check(
        'D14a a 413 leaves the batch due at once, no attempt counted, the answer kept',
        array_map(static fn (int $id): array => [$read($id)['state'], (int) $read($id)['attempts'], $read($id)['next_attempt_at'], $read($id)['last_error']], $four),
        array_fill(0, 4, [OutboundDelivery::STATE_PENDING, 0, null, 'HTTP 413: suite']),
    );
    $check('D14b the webhook\'s batch size is halved', $batchSize(), 2);
    $deliver($tooLarge);
    $check('D14c the next request carries half as many, and a 413 halves the size again', [$counts, $batchSize()], [[4, 2], 1]);
    $deliver($tooLarge);
    $check('D14d a single change answered 413 is given up', [$counts, $read($four[0])['state'], $read($four[0])['last_error']], [[4, 2, 1], OutboundDelivery::STATE_DEAD, 'HTTP 413: suite']);
    $batchSize(OutboundDelivery::BATCH);

    echo "D15 Retry-After\n";

    $setAside();
    $asked = $row(OutboundTopics::STOCK, $product + 44);
    $deliver(static fn (string $body): array => ['status' => 503, 'body' => '', 'error' => '', 'retryAfter' => WebhookClient::retryAfter(value: gmdate('D, d M Y H:i:s', time() + 600) . ' GMT', now: time())]);
    $check('D15a a Retry-After date further than the backoff step is the wait', $waitOf($asked) >= 590 && $waitOf($asked) <= 600, true);
    $then = gmmktime(8, 49, 0, 11, 6, 1994);
    $check(
        'D15b the IMF date, the RFC 850 date and the asctime date read the same seconds',
        [WebhookClient::retryAfter(value: 'Sun, 06 Nov 1994 08:49:37 GMT', now: $then), WebhookClient::retryAfter(value: 'Sunday, 06-Nov-94 08:49:37 GMT', now: $then), WebhookClient::retryAfter(value: 'Sun Nov  6 08:49:37 1994', now: $then)],
        [37, 37, 37],
    );
    $check(
        'D15c seconds are seconds, a date passed asks for none, anything else is nothing',
        [WebhookClient::retryAfter(value: ' 120 ', now: $then), WebhookClient::retryAfter(value: 'Sun, 06 Nov 1994 08:00:00 GMT', now: $then), WebhookClient::retryAfter(value: 'soon', now: $then), WebhookClient::retryAfter(value: '1.5', now: $then)],
        [120, 0, null, null],
    );

    // ── R: one change tried again from its row ──────────────────────────────
    echo "R one change tried again\n";

    $setAside();
    $given = static function (int $id) use ($db): void {
        $db->setQuery(
            'UPDATE ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_DEAD) . ', '
            . $db->quoteName('pending') . ' = NULL, ' . $db->quoteName('attempts') . ' = ' . (OutboundDelivery::RETRIES + 1) . ', '
            . $db->quoteName('dead_at') . ' = UTC_TIMESTAMP(6), ' . $db->quoteName('last_error') . ' = ' . $db->quote('HTTP 503') . ' WHERE ' . $db->quoteName('id') . ' = ' . $id,
        )->execute();
    };

    $lone = $row(OutboundTopics::STOCK, $product + 50);
    $given($lone);
    $check(
        'R1 a change given up, tried again, is put back: pending, attempts reset, due now',
        [OutboundConsumers::retryRow(rowId: $lone)['outcome'], $read($lone)['state'], (int) $read($lone)['pending'], (int) $read($lone)['attempts'], $read($lone)['next_attempt_at'], $read($lone)['dead_at']],
        [OutboundConsumers::ROW_BACK, OutboundDelivery::STATE_PENDING, 1, 0, null, null],
    );

    $covered = $row(OutboundTopics::STOCK, $product + 51);
    $given($covered);
    $row(OutboundTopics::STOCK, $product + 51);
    $check(
        'R2 one whose unit waits again is discarded as overtaken, the reason kept',
        [OutboundConsumers::retryRow(rowId: $covered)['outcome'], $read($covered)['state'], $read($covered)['last_error']],
        [OutboundConsumers::ROW_OVERTAKEN, OutboundDelivery::STATE_DISCARDED, 'COM_ALFA_OUTBOUND_REASON_OVERTAKEN'],
    );

    $older = $row(OutboundTopics::STOCK, $product + 52);
    $newer = $row(OutboundTopics::STOCK, $product + 52, OutboundDelivery::STATE_DEAD);
    $given($older);
    $given($newer);
    $check(
        'R3 one with an older change of its unit given up and not tried again is put back all the same',
        [OutboundConsumers::retryRow(rowId: $newer)['outcome'], $read($newer)['state'], $read($older)['state']],
        [OutboundConsumers::ROW_BACK, OutboundDelivery::STATE_PENDING, OutboundDelivery::STATE_DEAD],
    );

    $setAside();
    $opened = $row(OutboundTopics::ORDER_CREATED, $order + 5, more: ['payload' => '3']);
    $moved = $row(OutboundTopics::ORDER_STATUS, $order + 5, more: ['payload' => '3:4']);
    $deliver($down);
    $check('R4a the order\'s oldest change waits out its backoff, the later one with it', [(int) $read($opened)['attempts'], $read($opened)['next_attempt_at'] !== null, $read($moved)['next_attempt_at'] === $read($opened)['next_attempt_at']], [1, true, true]);
    $check(
        'R4b tried again, it is due now with its attempts kept, and the later one with it',
        [OutboundConsumers::retryRow(rowId: $opened)['outcome'], $read($opened)['next_attempt_at'], (int) $read($opened)['attempts'], $read($moved)['next_attempt_at']],
        [OutboundConsumers::ROW_DUE, null, 1, null],
    );
    $deliver($ok);
    $check('R4c a change sent is left as it is', [OutboundConsumers::retryRow(rowId: $opened)['outcome'], $read($opened)['state']], [OutboundConsumers::ROW_NOT_WAITING, OutboundDelivery::STATE_SENT]);

    try {
        OutboundConsumers::retryRow(rowId: PHP_INT_MAX);
        $gone = 'no refusal';
    } catch (\DomainException) {
        $gone = 'gone';
    }

    $check('R4d a change that does not exist is said gone', $gone, 'gone');

    // ── V: the secret kept sealed ───────────────────────────────────────────
    echo "V the secret kept sealed\n";

    $kept = static fn (): string => (string) $db->setQuery('SELECT ' . $db->quoteName('secret') . ' FROM ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' WHERE ' . $db->quoteName('id') . ' = ' . $consumer)->loadResult();
    $keep = static function (string $secret) use ($db, $consumer): void {
        $db->setQuery(
            $db->getQuery(true)->update($db->quoteName(OutboundFeed::CONSUMERS))->set($db->quoteName('secret') . ' = :secret')->where($db->quoteName('id') . ' = ' . $consumer)->bind(':secret', $secret),
        )->execute();
    };
    $sealed = $kept();
    $check('V1a the secret is kept sealed, never as made', [WebhookSecretVault::isSealed(kept: $sealed), str_contains($sealed, 'suite')], [true, false]);
    $check('V1b it opens to what was sealed', WebhookSecretVault::open(kept: $sealed), 'suite');

    $setAside();
    $signed = $row(OutboundTopics::STOCK, $product + 20);
    $signature = '';
    (new OutboundDelivery(
        vet: static fn (string $url): array => ['host' => 'suite.invalid', 'port' => 443, 'ip' => '192.0.2.1'],
        post: static function (string $url, array $vetted, string $body, array $headers) use (&$signature): array {
            $signature = WebhookSignature::verify(secret: 'suite', header: $headers[WebhookSignature::HEADER] ?? '', body: $body, now: time()) ? 'verified' : 'refused';

            return ['status' => 200, 'body' => '', 'error' => '', 'retryAfter' => null];
        },
    ))->run(consumerId: $consumer);
    $check('V1c the request is signed with the secret opened: the receiver verifies it', [$signature, $read($signed)['state']], ['verified', OutboundDelivery::STATE_SENT]);

    $setAside();
    $plain = $row(OutboundTopics::STOCK, $product + 21);
    $keep('suite');
    $posted = 0;
    $deliver(static function (string $body) use (&$posted, $ok): array {
        $posted++;

        return $ok($body);
    });
    $check('V2 a secret kept as made sends nothing: the change waits for a retry with the reason', [$posted, $read($plain)['state'], (int) $read($plain)['attempts'], $read($plain)['last_error']], [0, OutboundDelivery::STATE_PENDING, 1, WebhookSecretUnavailable::NOT_SEALED]);

    // The sealing of every secret kept as made, as the installation runs it, inside a transaction rolled back: the
    // suite's own secret is sealed, and no other webhook's secret is touched once the suite is done.
    $db->transactionStart();

    try {
        $first = WebhookSecretVault::sealKept(db: $db);
        $afterFirst = $kept();
        $second = WebhookSecretVault::sealKept(db: $db);
        $check('V3a the installation seals a secret kept as made', [$first >= 1, WebhookSecretVault::isSealed(kept: $afterFirst), WebhookSecretVault::open(kept: $afterFirst)], [true, true, 'suite']);
        $check('V3b a second run seals nothing', [$second, $kept() === $afterFirst], [0, true]);
    } finally {
        $db->transactionRollback();
    }

    $check('V3c the rollback left the suite\'s secret as it was', $kept(), 'suite');

    // A secret sealed under another site secret: the site's own secret is changed for the arm and put back.
    $siteSecret = (string) $app->get('secret');
    $app->set('secret', 'another site ' . bin2hex(random_bytes(4)));

    try {
        $foreign = WebhookSecretVault::seal(secret: 'suite');
    } finally {
        $app->set('secret', $siteSecret);
    }

    $keep($foreign);
    $setAside();
    $unopened = $row(OutboundTopics::STOCK, $product + 22);
    $posted = 0;
    $deliver(static function (string $body) use (&$posted, $ok): array {
        $posted++;

        return $ok($body);
    });
    $check('V4 a secret sealed under another site secret does not open: nothing is posted, the reason says why', [$posted, $read($unopened)['state'], $read($unopened)['last_error']], [0, OutboundDelivery::STATE_PENDING, WebhookSecretUnavailable::NOT_OPENED]);
    $keep(WebhookSecretVault::seal(secret: 'suite'));

    // ── D8: retention of a paused consumer's rows ───────────────────────────
    echo "D8 retention\n";

    $db->setQuery('UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('state') . ' = 0 WHERE ' . $db->quoteName('id') . ' = ' . $consumer)->execute();
    $old = $row(OutboundTopics::STOCK, $product + 2, OutboundDelivery::STATE_SENT, ['sent_at' => 'UTC_TIMESTAMP(6) - INTERVAL ' . (OutboundDelivery::SENT_KEEP_DAYS + 1) . ' DAY']);
    $fresh = $row(OutboundTopics::STOCK, $product + 3, OutboundDelivery::STATE_SENT, ['sent_at' => 'UTC_TIMESTAMP(6)']);

    // The retention pass is the shop's: it removes every consumer's settled rows past their keeping, the finished
    // tasks past theirs and the previous secrets past their overlap. Run inside a transaction rolled back, so the
    // shop's own rows it would remove are left to the shop's own retention, and only the suite's rows are judged.
    $db->transactionStart();

    try {
        TaskRetention::prune(budgetMs: 2000);
        $check('D8a a paused consumer\'s row past its keeping is gone', $read($old), null);
        $check('D8b a row within its keeping stays', $read($fresh)['state'] ?? null, OutboundDelivery::STATE_SENT);
    } finally {
        $db->transactionRollback();
    }
} finally {
    // Only what the suite made goes: its rows, its consumer, the delivery jobs its changes owed and the notice its
    // changes given up raised, by the key that names its consumer.
    $db->setQuery('DELETE FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE ' . $db->quoteName('consumer_id') . ' = ' . $consumer)->execute();
    $db->setQuery('DELETE FROM ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' WHERE ' . $db->quoteName('id') . ' = ' . $consumer)->execute();
    $db->setQuery('DELETE FROM ' . $db->quoteName(Tasks::TABLE) . ' WHERE ' . $db->quoteName('scope_key') . ' = ' . $db->quote('outbound.deliver:' . $consumer))->execute();
    $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_notifications') . ' WHERE ' . $db->quoteName('dedup_key') . ' = ' . $db->quote(OutboundConsumers::NOTICE . $consumer))->execute();
    OutboundFeed::forget();
}

echo "census\n";
$check('every table counted is as it was', $census(), $before);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail > 0 ? 1 : 0);

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Outbound;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Outbound\OutboundChange;
use Alfa\Component\Alfa\Administrator\Event\Outbound\OutboundDeliverEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Plugin\PluginUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskRetention;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Closure;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * One delivery of what a consumer is owed: the oldest due changes, up to the consumer's batch size (at most
 * {@see self::BATCH}), read with their values now and handed to the consumer in one batch, then each settled.
 *
 * - A webhook is posted the batch as signed JSON ({@see WebhookSignature}) at the address the guard vets, pinned to
 *   it: an envelope of the payload's version, the shop, the moment it was sent and the changes, kept under
 *   {@see self::BATCH_BYTES} (the changes past the bound wait for the next request, due at once). A 2xx answer takes
 *   every change of the batch. No answer, 401, 403, 408, 425, 429 or a 5xx retries the batch (a Retry-After, in
 *   seconds or as an HTTP date, longer than the backoff step is honoured): a 401 or 403 is a key being changed or a
 *   passing access problem on the receiver's side, which the next try may no longer meet. A redirect (3xx) is never
 *   followed and never retried blindly: it is the webhook's setup that is wrong, so the webhook is marked with the
 *   fault (the status and the Location the answer named, shown to staff with a notice), the batch stays due with no
 *   attempt counted, and nothing is sent to the webhook until staff save it or a test is taken. A 413 (the request too
 *   large) sends the same changes again at once in requests of half as many, the webhook's batch size halved for good
 *   (staff raise it again on its screen); a single change answered 413 is given up. Any other 4xx (404, a wrong
 *   address, among them) gives the batch up at once, the status and the first 255 bytes of the answer kept for staff.
 *   While a secret is replaced, the previous one signs alongside the new one for its overlap
 *   ({@see WebhookSignature::OVERLAP_HOURS}).
 * - A plugin consumer is handed the batch by its targeted onAlfaOutboundDeliver ({@see OutboundDeliverEvent}), its
 *   public method of that name, and answers each change. A plugin with no such method consumes nothing: its changes
 *   settle as no consumer (STATE_NO_CONSUMER), never as a failure. A plugin that cannot be booted leaves the batch
 *   waiting one backoff step, its attempts unchanged.
 *
 * Each change handed over keeps the moment of the attempt, how long it took and the change as it was told, which staff
 * read in its row. A retried change waits Tasks::BACKOFF_SECONDS for its count of failed attempts (60 seconds, 5
 * minutes, 30 minutes, 2 hours, 6 hours, 24 hours), each step spread by up to a tenth either way so the consumers a
 * passing fault met do not all come back at the same second; after the sixth retry fails it is given up (dead): staff
 * see it in Background and the notice, and may put it back or discard it, all of a consumer's at once or one change.
 * A stock or price change given up leaves its unit free to wait again, so the next change of the unit is told with the
 * newest figure. An order's change waits while an older change of the same order is neither sent nor given up, so an
 * order's changes arrive in the order they happened.
 *
 * Settled rows are removed by the runner's retention pass ({@see TaskRetention}), every consumer's alike, paused or
 * idle too: a sent change, or one no consumer took, after {@see self::SENT_KEEP_DAYS} days, a given up or discarded one
 * after {@see self::DEAD_KEEP_DAYS}.
 *
 * @since  2.3.0
 */
final class OutboundDelivery
{
    /** A change that waits to be told. @since 2.3.0 */
    public const STATE_PENDING = 'pending';

    /** A change the consumer took. @since 2.3.0 */
    public const STATE_SENT = 'sent';

    /** A change given up: after the last retry, or refused by the consumer for good. @since 2.3.0 */
    public const STATE_DEAD = 'dead';

    /** A change given up that staff discarded: never sent, no longer counted. @since 2.3.0 */
    public const STATE_DISCARDED = 'discarded';

    /** A change its plugin does not take (the plugin has no onAlfaOutboundDeliver): settled, never an error. @since 2.3.0 */
    public const STATE_NO_CONSUMER = 'no_consumer';

    /**
     * The most changes in one batch; a consumer's own batch size is at most this.
     *
     * @since  2.3.0
     */
    public const BATCH = 100;

    /**
     * The most bytes a webhook's request body carries: the changes that would take it past are left for the next
     * request. A single change is sent whatever its size.
     *
     * @since  2.3.0
     */
    public const BATCH_BYTES = 262144;

    /**
     * The version of a webhook's body, its "version" field: raised only by a change a receiver written for the version
     * before would read wrongly (a field removed, renamed or given another meaning); a field added keeps it.
     *
     * @since  2.3.0
     */
    public const PAYLOAD_VERSION = 1;

    /**
     * The retries a change is given before it is given up.
     *
     * @since  2.3.0
     */
    public const RETRIES = 6;

    /** Days a sent change is kept. @since 2.3.0 */
    public const SENT_KEEP_DAYS = 7;

    /** Days a change given up or discarded is kept. @since 2.3.0 */
    public const DEAD_KEEP_DAYS = 30;

    /**
     * The User-Agent of a webhook's request.
     *
     * @since  2.3.0
     */
    public const USER_AGENT = 'AlfaCommerce-Webhook';

    /**
     * How a webhook's body and each change in it are written: one encoding, so a change's own text is exactly its part
     * of the body.
     *
     * @since  2.3.0
     */
    private const JSON_FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    /**
     * How an address is vetted before a webhook is posted to it: OutboundAddressGuard::vet() unless another check is
     * given.
     *
     * @var Closure(string): array{host: string, port: int, ip: string}
     *
     * @since  2.3.0
     */
    private readonly Closure $vet;

    /**
     * How a webhook's request is posted: the client's post() unless another is given (a suite's stand in).
     *
     * @var Closure(string, array, string, array): array{status: int, body: string, error: string, retryAfter: int|null, location?: string}
     *
     * @since  2.3.0
     */
    private readonly Closure $post;

    /**
     * @param WebhookClient $client The client that posts a webhook's request.
     * @param Closure|null $vet How an address is vetted; null for OutboundAddressGuard::vet().
     * @param Closure|null $post How a request is posted; null for the client's post().
     * @param int $bodyBytes The most bytes a request's body carries: {@see self::BATCH_BYTES} unless a suite asks less.
     *
     * @since  2.3.0
     */
    public function __construct(
        private readonly WebhookClient $client = new WebhookClient(),
        ?Closure $vet = null,
        ?Closure $post = null,
        private readonly int $bodyBytes = self::BATCH_BYTES,
    ) {
        $this->vet = $vet ?? static fn (string $url): array => OutboundAddressGuard::vet(url: $url);
        $this->post = $post ?? fn (string $url, array $vetted, string $body, array $headers): array => $this->client->post(url: $url, vetted: $vetted, body: $body, headers: $headers);
    }

    /**
     * Deliver one batch of a consumer's due changes.
     *
     * @param int $consumerId The consumer.
     *
     * @return array{units: int, more: bool} The changes handed over, and whether more are due now.
     *
     * @since  2.3.0
     */
    public function run(int $consumerId): array
    {
        $db = OutboundConsumers::db();
        $consumer = OutboundConsumers::find(id: $consumerId);

        // Paused, or a webhook whose address answered a redirect: nothing is sent until it is resumed or mended.
        if ($consumer === null || (int) $consumer->state !== 1 || $consumer->fault_status !== null) {
            return ['units' => 0, 'more' => false];
        }

        $rows = $this->due(db: $db, consumerId: $consumerId, limit: max(1, min(self::BATCH, (int) $consumer->batch_size)));

        if ($rows === []) {
            return ['units' => 0, 'more' => false];
        }

        // The batch's stock and price rows stop standing for their units before the values are read: a change of a
        // unit during the delivery queues a row of its own, told with the newer figure next time.
        $this->release(db: $db, rows: $rows);
        $values = OutboundValues::for(rows: $rows);
        $started = hrtime(true);
        $outcome = (string) $consumer->kind === OutboundConsumers::KIND_PLUGIN
            ? $this->toPlugin(consumer: $consumer, rows: $rows, values: $values)
            : $this->toWebhook(consumer: $consumer, rows: $rows, values: $values);
        $took = $outcome['told'] === [] ? null : (int) min(4294967295, intdiv(hrtime(true) - $started, 1000000));

        $this->settle(db: $db, consumerId: $consumerId, rows: $rows, answers: $outcome['answers'], retryAfter: $outcome['retryAfter'], told: $outcome['told'], took: $took);

        // A request the receiver found too large: the next ones carry half as many changes.
        if ($outcome['split'] > 1) {
            OutboundConsumers::lowerBatch(id: $consumerId, size: intdiv($outcome['split'], 2));
        }

        if (isset($outcome['fault'])) {
            OutboundConsumers::noteFault(id: $consumerId, status: $outcome['fault']['status'], location: $outcome['fault']['location']);
        }

        OutboundConsumers::noteAttempt(id: $consumerId, ok: $outcome['ok'], result: $outcome['result'], took: $took);
        OutboundConsumers::syncNotice(consumerId: $consumerId);

        return ['units' => \count($rows) - $outcome['cut'], 'more' => $this->due(db: $db, consumerId: $consumerId, limit: 1) !== []];
    }

    /**
     * The body of a webhook's request for some changes.
     *
     * @param list<array<string, mixed>> $changes The changes as they are told.
     *
     * @since  2.3.0
     */
    public static function body(array $changes): string
    {
        return json_encode(
            ['version' => self::PAYLOAD_VERSION, 'shop' => OutboundValues::shop(), 'sent_at' => gmdate('Y-m-d\TH:i:s\Z'), 'changes' => $changes],
            self::JSON_FLAGS,
        );
    }

    /**
     * Post a body to a webhook, signed: what a batch and a test both send.
     *
     * @param object $consumer The webhook's row (url, the secret as kept, and the previous one with its overlap).
     * @param string $body The body.
     * @param string $deliveryId What X-Alfa-Delivery says: the first and last change of the batch.
     *
     * @return array{status: int, body: string, error: string, retryAfter: int|null, location: string}
     *
     * @throws OutboundAddressRefused When the address is refused; nothing was sent.
     * @throws WebhookSecretUnavailable When the secret cannot be opened; nothing was sent.
     *
     * @since  2.3.0
     */
    public function post(object $consumer, string $body, string $deliveryId): array
    {
        $url = (string) $consumer->url;
        $previous = OutboundConsumers::overlaps(consumer: $consumer) ? WebhookSecretVault::open(kept: (string) $consumer->previous_secret) : null;
        $signature = WebhookSignature::header(secret: WebhookSecretVault::open(kept: (string) $consumer->secret), timestamp: time(), body: $body, previous: $previous);
        $vetted = ($this->vet)($url);

        return ($this->post)($url, $vetted, $body, [
            'Content-Type' => 'application/json',
            'User-Agent' => self::USER_AGENT,
            'X-Alfa-Delivery' => $deliveryId,
            WebhookSignature::HEADER => $signature,
        ]);
    }

    /**
     * Hand a batch to a webhook: the changes in their order up to the body's bound, the rest left due at once.
     *
     * @param object $consumer The consumer's row.
     * @param list<object> $rows The batch.
     * @param array<int, array<string, mixed>> $values The changes as they are told, by row id.
     *
     * @return array{answers: array<int, array{0: string, 1: string}>, retryAfter: int|null, ok: bool, result: string, told: array<int, string>, split: int, cut: int, fault?: array{status: int, location: string}}
     *
     * @since  2.3.0
     */
    private function toWebhook(object $consumer, array $rows, array $values): array
    {
        $ids = array_map(static fn (object $row): int => (int) $row->id, $rows);
        $answers = array_fill_keys($ids, ['later', '']);

        try {
            // Each change's own text, as it stands in the body: the body is cut before the change that would take it
            // past its bound (one change at least).
            $told = [];
            $bytes = \strlen(self::body(changes: []));

            foreach ($ids as $id) {
                $part = json_encode($values[$id] ?? [], self::JSON_FLAGS);
                $grown = $bytes + \strlen($part) + ($told === [] ? 0 : 1);

                if ($told !== [] && $grown > $this->bodyBytes) {
                    break;
                }

                $told[$id] = $part;
                $bytes = $grown;
            }

            $sent = array_keys($told);
            $all = static fn (string $answer, string $reason): array => array_replace($answers, array_fill_keys($sent, [$answer, $reason]));
            $changes = array_map(static fn (int $id): array => $values[$id] ?? [], $sent);
            $answer = $this->post(consumer: $consumer, body: self::body(changes: $changes), deliveryId: min($sent) . '-' . max($sent));
        } catch (OutboundAddressRefused | WebhookSecretUnavailable $e) {
            return ['answers' => array_fill_keys($ids, ['retry', $e->reason]), 'retryAfter' => null, 'ok' => false, 'result' => $e->reason, 'told' => [], 'split' => 0, 'cut' => 0];
        } catch (Throwable $e) {
            Log::add('Outgoing notifications: the webhook #' . (int) $consumer->id . ' could not be posted: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, OutboundFeed::LOG);

            return ['answers' => array_fill_keys($ids, ['retry', $e::class]), 'retryAfter' => null, 'ok' => false, 'result' => $e::class, 'told' => [], 'split' => 0, 'cut' => 0];
        }

        $status = $answer['status'];
        $outcome = ['retryAfter' => null, 'ok' => false, 'told' => $told, 'split' => 0, 'cut' => \count($ids) - \count($told)];

        if ($status >= 200 && $status < 300) {
            return ['answers' => $all('delivered', ''), 'ok' => true, 'result' => 'HTTP ' . $status] + $outcome;
        }

        if ($status === 0) {
            $reason = 'No answer: ' . $answer['error'];

            return ['answers' => $all('retry', $reason), 'result' => $reason] + $outcome;
        }

        // A redirect: the webhook's address is wrong, and the next try would meet the same answer. Never followed; the
        // batch stays due with no attempt counted, and the webhook is marked with the fault until staff mend it.
        if ($status >= 300 && $status < 400) {
            $location = (string) ($answer['location'] ?? '');
            $reason = 'HTTP ' . $status . ($location !== '' ? ' to ' . $location : '');

            return ['answers' => $all('later', $reason), 'result' => $reason, 'fault' => ['status' => $status, 'location' => $location]] + $outcome;
        }

        $reason = 'HTTP ' . $status . ($answer['body'] !== '' ? ': ' . $answer['body'] : '');

        // Too large for the receiver: the same changes go again at once, in requests of half as many; one change alone
        // cannot be made smaller and is given up.
        if ($status === 413) {
            return \count($told) > 1
                ? ['answers' => $all('later', $reason), 'result' => $reason, 'split' => \count($told)] + $outcome
                : ['answers' => $all('refused', $reason), 'result' => $reason] + $outcome;
        }

        if (self::retriable(status: $status)) {
            return ['answers' => $all('retry', $reason), 'retryAfter' => $answer['retryAfter'], 'result' => $reason] + $outcome;
        }

        return ['answers' => $all('refused', $reason), 'result' => $reason] + $outcome;
    }

    /**
     * Hand a batch to a plugin consumer, booted for the work whatever its Access (the delivery runs as the system, not
     * as the visitor whose request ran the runner): a plugin that is disabled, missing or cannot be loaded holds the
     * batch one backoff step with no attempt counted.
     *
     * @param object $consumer The consumer's row.
     * @param list<object> $rows The batch.
     * @param array<int, array<string, mixed>> $values The changes as they are told, by row id.
     *
     * @return array{answers: array<int, array{0: string, 1: string}>, retryAfter: int|null, ok: bool, result: string, told: array<int, string>, split: int, cut: int}
     *
     * @since  2.3.0
     */
    private function toPlugin(object $consumer, array $rows, array $values): array
    {
        $ids = array_map(static fn (object $row): int => (int) $row->id, $rows);
        $all = static fn (string $answer, string $reason): array => array_fill_keys($ids, [$answer, $reason]);
        $helper = AlfaPluginHelper::get();

        try {
            $plugin = PluginId::of((string) $consumer->plugin);
            $loaded = $helper->bootForWork($plugin);
        } catch (PluginUnavailable $e) {
            return ['answers' => $all('hold', ErrorText::of($e)), 'retryAfter' => null, 'ok' => false, 'result' => ErrorText::of($e), 'told' => [], 'split' => 0, 'cut' => 0];
        }

        if (!$helper->declares($loaded, OutboundDeliverEvent::NAME)) {
            $reason = 'The plugin ' . $plugin . ' has no ' . OutboundDeliverEvent::NAME . '(): no consumer.';

            return ['answers' => $all('none', $reason), 'retryAfter' => null, 'ok' => true, 'result' => $reason, 'told' => [], 'split' => 0, 'cut' => 0];
        }

        // The changes as the plugin is handed them, for staff to read in each row; never a reason the batch fails.
        $told = [];

        foreach ($ids as $id) {
            $told[$id] = (string) json_encode($values[$id] ?? [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }

        $changes = [];

        foreach ($rows as $row) {
            $id = (int) $row->id;
            $told = $values[$id] ?? [];
            $changes[] = new OutboundChange(
                id: $id,
                topic: (string) $row->topic,
                subjectId: (int) $row->subject_id,
                unitId: (int) $row->unit_id,
                occurredAt: (string) ($told['occurred_at'] ?? ''),
                attempts: (int) $row->attempts,
                values: $told,
            );
        }

        $event = new OutboundDeliverEvent(consumerId: (int) $consumer->id, changes: $changes);

        try {
            $helper->dispatchTo($loaded, $event);
        } catch (Throwable $e) {
            Log::add('Outgoing notifications: the plugin ' . $plugin . ' failed on a batch of ' . \count($ids) . ' changes; every one is retried: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, OutboundFeed::LOG);
            $reason = 'The plugin ' . $plugin . ' failed (' . $e::class . '); see the log ' . OutboundFeed::LOG . '.';

            return ['answers' => $all('retry', $reason), 'retryAfter' => null, 'ok' => false, 'result' => $reason, 'told' => $told, 'split' => 0, 'cut' => 0];
        }

        $answers = $all('retry', 'The plugin gave no answer for this change.');
        $delivered = 0;

        foreach ($event->answers() as $id => [$answer, $reason]) {
            $answers[$id] = [$answer, $reason];
            $delivered += $answer === 'delivered' ? 1 : 0;
        }

        return ['answers' => $answers, 'retryAfter' => null, 'ok' => $delivered === \count($ids), 'result' => $delivered . ' / ' . \count($ids) . ' delivered', 'told' => $told, 'split' => 0, 'cut' => 0];
    }

    /**
     * Whether a webhook's status is retried: 401 or 403 (a key being changed, a passing access problem), 408, 425, 429
     * or a 5xx. A redirect is the webhook's setup fault, a 413 a split, and any other 4xx is given up at once.
     *
     * @param int $status The status.
     *
     * @since  2.3.0
     */
    private static function retriable(int $status): bool
    {
        return \in_array($status, [401, 403, 408, 425, 429], true) || $status >= 500;
    }

    /**
     * The consumer's oldest due changes: pending and due, in id order, an order's change only while no older change of
     * the same order waits.
     *
     * @param DatabaseDriver $db The connection.
     * @param int $consumerId The consumer.
     * @param int $limit The most rows.
     *
     * @return list<object>
     *
     * @since  2.3.0
     */
    private function due(DatabaseDriver $db, int $consumerId, int $limit = self::BATCH): array
    {
        $pending = self::STATE_PENDING;
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'topic', 'subject_id', 'unit_id', 'payload', 'attempts', 'created']))
                ->from($db->quoteName(OutboundFeed::DELIVERIES))
                ->where($db->quoteName('consumer_id') . ' = :consumer')
                ->where($db->quoteName('state') . ' = :state')
                ->where('(' . $db->quoteName('next_attempt_at') . ' IS NULL OR ' . $db->quoteName('next_attempt_at') . ' <= UTC_TIMESTAMP(6))')
                ->order($db->quoteName('id') . ' ASC')
                ->bind(':consumer', $consumerId, ParameterType::INTEGER)
                ->bind(':state', $pending),
            0,
            $limit === 1 ? self::BATCH : $limit,
        )->loadObjectList() ?: [];

        $orders = [];

        foreach ($rows as $row) {
            if (!\in_array((string) $row->topic, OutboundTopics::MERGED, true)) {
                $orders[(int) $row->subject_id] = true;
            }
        }

        // The oldest waiting change of each order, due or not: only it may go now.
        $first = [];

        if ($orders !== []) {
            $topics = OutboundTopics::ORDERS;
            $first = KeyedColumn::read(
                db: $db,
                query: $db->getQuery(true)
                    ->select($db->quoteName('subject_id') . ', MIN(' . $db->quoteName('id') . ') AS ' . $db->quoteName('first_id'))
                    ->from($db->quoteName(OutboundFeed::DELIVERIES))
                    ->where($db->quoteName('consumer_id') . ' = :consumer')
                    ->where($db->quoteName('state') . ' = :state')
                    ->whereIn($db->quoteName('topic'), $topics, ParameterType::STRING)
                    ->whereIn($db->quoteName('subject_id'), array_keys($orders))
                    ->group($db->quoteName('subject_id'))
                    ->bind(':consumer', $consumerId, ParameterType::INTEGER)
                    ->bind(':state', $pending),
                key: 'subject_id',
                column: 'first_id',
            );
        }

        $out = [];

        foreach ($rows as $row) {
            if (!\in_array((string) $row->topic, OutboundTopics::MERGED, true) && (int) ($first[(int) $row->subject_id] ?? 0) !== (int) $row->id) {
                continue;
            }

            $out[] = $row;

            if (\count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * The batch's stock and price rows no longer stand as their units' waiting row (pending cleared), so a change of a
     * unit while the batch is delivered queues a row of its own. A statement of its own, before the values are read:
     * no transaction is held during the delivery.
     *
     * @param DatabaseDriver $db The connection.
     * @param list<object> $rows The batch.
     *
     * @since  2.3.0
     */
    private function release(DatabaseDriver $db, array $rows): void
    {
        $ids = [];

        foreach ($rows as $row) {
            if (\in_array((string) $row->topic, OutboundTopics::MERGED, true)) {
                $ids[] = (int) $row->id;
            }
        }

        if ($ids !== []) {
            $db->setQuery(
                'UPDATE ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET ' . $db->quoteName('pending') . ' = NULL WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', $ids) . ')',
            )->execute();
        }
    }

    /**
     * Settle a batch by its answers, in one transaction: taken, retried on the backoff (given up after the last
     * retry), given up at once, taken by no consumer, held one backoff step without counting an attempt, or left due
     * at once without counting one (a change past the body's bound, or of a request the receiver found too large). A
     * stock or price row retried, held or left stands for its unit again (pending), unless a newer change of the unit
     * already waits: then it is discarded as overtaken, the waiting row telling the unit's value. An order's row
     * retried or held takes its later rows along to the same moment, so none of them is read as due while the oldest
     * waits. Each change handed over keeps the moment of the attempt, how long it took and the change as it was told.
     *
     * @param DatabaseDriver $db The connection.
     * @param int $consumerId The consumer.
     * @param list<object> $rows The batch.
     * @param array<int, array{0: string, 1: string}> $answers By row id: delivered, retry, refused, none, hold or later,
     *                                                         and why.
     * @param int|null $retryAfter Seconds the consumer asked to wait, or null.
     * @param array<int, string> $told By row id, the change as it was told, for the changes handed over.
     * @param int|null $took Milliseconds the hand-over took; null when nothing was handed over.
     *
     * @since  2.3.0
     */
    private function settle(DatabaseDriver $db, int $consumerId, array $rows, array $answers, ?int $retryAfter, array $told, ?int $took): void
    {
        $db->transactionStart(true);

        try {
            foreach ($rows as $row) {
                $id = (int) $row->id;
                [$answer, $reason] = $answers[$id] ?? ['retry', 'No answer for this change.'];
                $failed = (int) $row->attempts + 1;
                $merged = \in_array((string) $row->topic, OutboundTopics::MERGED, true);
                $waitsAgain = $merged && (\in_array($answer, ['hold', 'later'], true) || ($answer === 'retry' && $failed <= self::RETRIES));

                // A unit whose newer change waits already: this one is overtaken and discarded.
                if ($waitsAgain && OutboundFeed::waiting(consumerId: $consumerId, topic: (string) $row->topic, itemId: (int) $row->subject_id, unitId: (int) $row->unit_id)) {
                    $this->discard(db: $db, id: $id, reason: 'COM_ALFA_OUTBOUND_REASON_OVERTAKEN');

                    continue;
                }

                // An order's change left for the next request without being handed over: it is due as it was.
                if ($answer === 'later' && $reason === '' && !$waitsAgain && !isset($told[$id])) {
                    continue;
                }

                $query = $db->getQuery(true)->update($db->quoteName(OutboundFeed::DELIVERIES))->where($db->quoteName('id') . ' = ' . $id);
                $waitUntil = null;

                if ($waitsAgain) {
                    $query->set($db->quoteName('pending') . ' = 1');
                }

                if (isset($told[$id])) {
                    $query->set($db->quoteName('last_attempt_at') . ' = UTC_TIMESTAMP(6)')
                        ->set($db->quoteName('last_duration_ms') . ' = ' . ($took === null ? 'NULL' : $took))
                        ->set($db->quoteName('sent_json') . ' = ' . $db->quote($told[$id]));
                }

                if ($answer === 'delivered') {
                    $query->set($db->quoteName('state') . ' = ' . $db->quote(self::STATE_SENT))
                        ->set($db->quoteName('pending') . ' = NULL')
                        ->set($db->quoteName('sent_at') . ' = UTC_TIMESTAMP(6)')
                        ->set($db->quoteName('last_error') . ' = ' . $db->quote(''));
                } elseif ($answer === 'refused' || ($answer === 'retry' && $failed > self::RETRIES)) {
                    $query->set($db->quoteName('state') . ' = ' . $db->quote(self::STATE_DEAD))
                        ->set($db->quoteName('pending') . ' = NULL')
                        ->set($db->quoteName('attempts') . ' = ' . min(65535, $failed))
                        ->set($db->quoteName('dead_at') . ' = UTC_TIMESTAMP(6)')
                        ->set($db->quoteName('last_error') . ' = ' . $db->quote(substr($reason, 0, 500)));
                } elseif ($answer === 'none') {
                    $query->set($db->quoteName('state') . ' = ' . $db->quote(self::STATE_NO_CONSUMER))
                        ->set($db->quoteName('pending') . ' = NULL')
                        ->set($db->quoteName('sent_at') . ' = UTC_TIMESTAMP(6)')
                        ->set($db->quoteName('last_error') . ' = ' . $db->quote(substr($reason, 0, 500)));
                } elseif ($answer === 'hold') {
                    $waitUntil = 'UTC_TIMESTAMP(6) + INTERVAL ' . self::backoff(step: (int) $row->attempts) . ' SECOND';
                    $query->set($db->quoteName('next_attempt_at') . ' = ' . $waitUntil)
                        ->set($db->quoteName('last_error') . ' = ' . $db->quote(substr($reason, 0, 500)));
                } elseif ($answer === 'later') {
                    // Due again at once, its attempts as they were; the reason kept only when it was handed over.
                    if ($reason !== '') {
                        $query->set($db->quoteName('last_error') . ' = ' . $db->quote(substr($reason, 0, 500)));
                    }
                } else {
                    // A Retry-After longer than the step is the wait itself, never spread.
                    $wait = max(self::backoff(step: $failed - 1), min((int) $retryAfter, 86400));
                    $waitUntil = 'UTC_TIMESTAMP(6) + INTERVAL ' . $wait . ' SECOND';
                    $query->set($db->quoteName('attempts') . ' = ' . $failed)
                        ->set($db->quoteName('next_attempt_at') . ' = ' . $waitUntil)
                        ->set($db->quoteName('last_error') . ' = ' . $db->quote(substr($reason, 0, 500)));
                }

                try {
                    $db->setQuery($query)->execute();
                } catch (Throwable $e) {
                    // The unit's newer change was queued between the check and this write: overtaken all the same.
                    if (!$waitsAgain || MysqlError::number(error: $e) !== 1062) {
                        throw $e;
                    }

                    $this->discard(db: $db, id: $id, reason: 'COM_ALFA_OUTBOUND_REASON_OVERTAKEN');
                }

                // An order's later changes wait with its oldest one, to the very moment written on it (read back from
                // the row, not the clock again), so none of them is read as due while it waits.
                if ($waitUntil !== null && !$merged) {
                    $table = $db->quoteName(OutboundFeed::DELIVERIES);
                    $db->setQuery(
                        'UPDATE ' . $table . ' AS ' . $db->quoteName('d')
                        . ' INNER JOIN (SELECT ' . $db->quoteName('next_attempt_at') . ' AS ' . $db->quoteName('at') . ' FROM ' . $table . ' WHERE ' . $db->quoteName('id') . ' = ' . $id . ') AS ' . $db->quoteName('o')
                        . ' SET ' . $db->quoteName('d.next_attempt_at') . ' = ' . $db->quoteName('o.at')
                        . ' WHERE ' . $db->quoteName('d.consumer_id') . ' = ' . $consumerId
                        . ' AND ' . $db->quoteName('d.subject_id') . ' = ' . (int) $row->subject_id
                        . ' AND ' . $db->quoteName('d.state') . ' = ' . $db->quote(self::STATE_PENDING)
                        . ' AND ' . $db->quoteName('d.id') . ' > ' . $id
                        . ' AND ' . $db->quoteName('d.topic') . ' IN (' . implode(', ', array_map([$db, 'quote'], OutboundTopics::ORDERS)) . ')',
                    )->execute();
                }
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }
    }

    /**
     * The wait of a backoff step, spread by up to a tenth either way: Tasks::BACKOFF_SECONDS for the step (the last
     * step for any after it), so consumers a passing fault met together do not all come back at the same second.
     *
     * @param int $step The step: the failed attempts before this one.
     *
     * @since  2.3.0
     */
    private static function backoff(int $step): int
    {
        $base = Tasks::BACKOFF_SECONDS[max(0, min($step, \count(Tasks::BACKOFF_SECONDS) - 1))];
        $spread = intdiv($base, 10);

        return $base + random_int(-$spread, $spread);
    }

    /**
     * Discard one row for a reason: never sent, no longer counted, removed with the other settled rows.
     *
     * @param DatabaseDriver $db The connection.
     * @param int $id The row.
     * @param string $reason Why, a language key.
     *
     * @since  2.3.0
     */
    private function discard(DatabaseDriver $db, int $id, string $reason): void
    {
        $db->setQuery(
            $db->getQuery(true)->update($db->quoteName(OutboundFeed::DELIVERIES))
                ->set($db->quoteName('state') . ' = ' . $db->quote(self::STATE_DISCARDED))
                ->set($db->quoteName('pending') . ' = NULL')
                ->set($db->quoteName('dead_at') . ' = UTC_TIMESTAMP(6)')
                ->set($db->quoteName('last_error') . ' = ' . $db->quote($reason))
                ->where($db->quoteName('id') . ' = ' . $id),
        )->execute();
    }

    /**
     * Remove settled rows past their keeping, of every consumer: sent, or taken by no consumer, after SENT_KEEP_DAYS;
     * given up or discarded after DEAD_KEEP_DAYS. A batch at a time, for the retention pass that loops until none is
     * left.
     *
     * @param int $limit The most rows removed.
     *
     * @return int The rows removed.
     *
     * @since  2.3.0
     */
    public static function pruneSettled(int $limit): int
    {
        $db = OutboundConsumers::db();
        $db->setQuery(
            'DELETE FROM ' . $db->quoteName(OutboundFeed::DELIVERIES)
            . ' WHERE (' . $db->quoteName('state') . ' IN (' . $db->quote(self::STATE_SENT) . ', ' . $db->quote(self::STATE_NO_CONSUMER) . ') AND ' . $db->quoteName('sent_at') . ' < UTC_TIMESTAMP(6) - INTERVAL ' . self::SENT_KEEP_DAYS . ' DAY)'
            . ' OR (' . $db->quoteName('state') . ' IN (' . $db->quote(self::STATE_DEAD) . ', ' . $db->quote(self::STATE_DISCARDED) . ') AND ' . $db->quoteName('dead_at') . ' < UTC_TIMESTAMP(6) - INTERVAL ' . self::DEAD_KEEP_DAYS . ' DAY)'
            . ' LIMIT ' . max(1, $limit),
        )->execute();

        return (int) $db->getAffectedRows();
    }
}

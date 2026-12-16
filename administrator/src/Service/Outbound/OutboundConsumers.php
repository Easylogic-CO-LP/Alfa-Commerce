<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Outbound;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Event\Outbound\OutboundTopicsEvent;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\AlfaPluginHelper;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Plugin\PluginUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\OutboundDeliveryJob;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskRetention;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * The consumers of the shop's changes and what staff do with them: the rows of Background' card of outgoing
 * notifications, the changes given up put back or discarded, a consumer paused and resumed, a webhook's test, and the
 * row of a plugin consumer kept in step with the plugin (its topics when it is saved, paused when it is disabled,
 * removed with it).
 *
 * @since  3.0.0
 */
final class OutboundConsumers
{
    /** Core posts signed JSON to an address. @since 3.0.0 */
    public const KIND_WEBHOOK = 'webhook';

    /** An alfa plugin delivers through its own client. @since 3.0.0 */
    public const KIND_PLUGIN = 'plugin';

    /**
     * The prefix of the notice of a consumer's changes given up: the consumer's id follows.
     *
     * @since  3.0.0
     */
    public const NOTICE = 'alfa.outbound.dead:';

    /**
     * The prefix of the notice of a webhook whose address answered a redirect: the consumer's id follows.
     *
     * @since  3.0.0
     */
    public const FAULT_NOTICE = 'alfa.outbound.fault:';

    /**
     * The most changes given up one Retry puts back: a batch size, the rows one statement of the shop's own clean-up
     * changes ({@see TaskRetention::BATCH}), so a consumer with many keeps the request short. Retry says when more
     * remain, and the next Retry puts back the next ones.
     *
     * @since  3.0.0
     */
    public const RETRY_BATCH = TaskRetention::BATCH;

    /**
     * Where the notice leads.
     *
     * @since  3.0.0
     */
    public const URL = 'index.php?option=com_alfa&view=outbound';

    /** A change given up, put back in the queue. @since 3.0.0 */
    public const ROW_BACK = 'back';

    /** A change given up, discarded instead of put back: a newer change tells what it would. @since 3.0.0 */
    public const ROW_OVERTAKEN = 'overtaken';

    /** A change that waited out a backoff or a hold, due now. @since 3.0.0 */
    public const ROW_DUE = 'due';

    /** A change in no state to try again: sent, discarded, or due already. @since 3.0.0 */
    public const ROW_NOT_WAITING = 'not_waiting';

    /**
     * The connection, as the driver whose transaction levels Alfa keeps.
     *
     * @since  3.0.0
     */
    public static function db(): DatabaseDriver
    {
        return TransactionState::driver(Factory::getContainer()->get(DatabaseInterface::class));
    }

    /**
     * One consumer's row, or null.
     *
     * @param int $id The consumer.
     *
     * @since  3.0.0
     */
    public static function find(int $id): ?object
    {
        if ($id <= 0) {
            return null;
        }

        $db = self::db();

        return $db->setQuery(
            $db->getQuery(true)->select('*')->from($db->quoteName(OutboundFeed::CONSUMERS))->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER),
        )->loadObject() ?: null;
    }

    /**
     * The consumer row core keeps for a plugin, or null when the plugin consumes no change.
     *
     * @api READ ONLY: the consumer id of a plugin consumer, what OutboundFeed::waiting() asks with.
     *
     * @param PluginId $plugin The plugin.
     *
     * @since  3.0.0
     */
    public static function ofPlugin(PluginId $plugin): ?int
    {
        $db = self::db();
        $key = (string) $plugin;
        $id = (int) $db->setQuery(
            $db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName(OutboundFeed::CONSUMERS))
                ->where($db->quoteName('plugin') . ' = :plugin')->bind(':plugin', $key),
        )->loadResult();

        return $id > 0 ? $id : null;
    }

    /**
     * The card's rows: each consumer with its kind, topics, state, what waits, what was given up, and its last attempt.
     *
     * @return list<array<string, mixed>>
     *
     * @since  3.0.0
     */
    public static function cardRows(): array
    {
        $db = self::db();
        $counts = [];

        foreach ($db->setQuery(
            'SELECT ' . $db->quoteName('consumer_id') . ', ' . $db->quoteName('state') . ', COUNT(*) AS ' . $db->quoteName('n')
            . ' FROM ' . $db->quoteName(OutboundFeed::DELIVERIES)
            . ' WHERE ' . $db->quoteName('state') . ' IN (' . $db->quote(OutboundDelivery::STATE_PENDING) . ', ' . $db->quote(OutboundDelivery::STATE_DEAD) . ')'
            . ' GROUP BY ' . $db->quoteName('consumer_id') . ', ' . $db->quoteName('state'),
        )->loadObjectList() ?: [] as $count) {
            $counts[(int) $count->consumer_id][(string) $count->state] = (int) $count->n;
        }

        $rows = [];

        foreach ($db->setQuery(
            'SELECT ' . implode(', ', $db->quoteName(['id', 'kind', 'plugin', 'name', 'url', 'topics', 'state', 'last_attempt_at', 'last_ok', 'last_result', 'last_duration_ms', 'fault_status', 'fault_location']))
            . ' FROM ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' ORDER BY ' . $db->quoteName('name') . ', ' . $db->quoteName('id'),
        )->loadObjectList() ?: [] as $consumer) {
            $id = (int) $consumer->id;
            $rows[] = [
                'id' => $id,
                'kind' => (string) $consumer->kind,
                'plugin' => (string) ($consumer->plugin ?? ''),
                'name' => (string) $consumer->name,
                'host' => (string) (parse_url((string) $consumer->url, PHP_URL_HOST) ?: ''),
                'topics' => OutboundTopics::parse(topics: (string) $consumer->topics),
                'state' => (int) $consumer->state,
                'waiting' => $counts[$id][OutboundDelivery::STATE_PENDING] ?? 0,
                'dead' => $counts[$id][OutboundDelivery::STATE_DEAD] ?? 0,
                'lastAttemptAt' => $consumer->last_attempt_at === null ? '' : (string) $consumer->last_attempt_at,
                'lastOk' => $consumer->last_ok === null ? null : (int) $consumer->last_ok === 1,
                'lastResult' => (string) $consumer->last_result,
                'lastDurationMs' => $consumer->last_duration_ms === null ? null : (int) $consumer->last_duration_ms,
                'faultStatus' => $consumer->fault_status === null ? null : (int) $consumer->fault_status,
                'faultLocation' => (string) $consumer->fault_location,
            ];
        }

        return $rows;
    }

    /**
     * What one consumer is owed, as the Webhooks list counts it: its changes waiting and its changes given up.
     *
     * @api READ ONLY: how many changes wait for a consumer and how many were given up.
     *
     * @param int $id The consumer.
     *
     * @return array{waiting: int, dead: int}
     *
     * @since  3.0.0
     */
    public static function owed(int $id): array
    {
        $db = self::db();
        $counts = KeyedColumn::read(
            db: $db,
            query: $db->getQuery(true)
                ->select($db->quoteName('state'))
                ->select('COUNT(*) AS ' . $db->quoteName('n'))
                ->from($db->quoteName(OutboundFeed::DELIVERIES))
                ->where($db->quoteName('consumer_id') . ' = :id')
                ->whereIn($db->quoteName('state'), [OutboundDelivery::STATE_PENDING, OutboundDelivery::STATE_DEAD], ParameterType::STRING)
                ->group($db->quoteName('state'))
                ->bind(':id', $id, ParameterType::INTEGER),
            key: 'state',
            column: 'n',
        );

        return [
            'waiting' => (int) ($counts[OutboundDelivery::STATE_PENDING] ?? 0),
            'dead' => (int) ($counts[OutboundDelivery::STATE_DEAD] ?? 0),
        ];
    }

    /**
     * Put a consumer's changes given up back in the queue, their attempts reset, the oldest first and at most
     * {@see self::RETRY_BATCH} at a time, by the rules of {@see self::putBack()}.
     *
     * @param int $id The consumer.
     *
     * @return array{back: int, overtaken: int, more: bool} The changes put back, the ones discarded as overtaken (a newer
     *                                                      change of the unit waits, or a later change of the order was
     *                                                      delivered), and whether changes given up remain after the batch.
     *
     * @throws DomainException When there is no such consumer.
     *
     * @since  3.0.0
     */
    public static function retryDead(int $id): array
    {
        $db = self::db();
        self::existing(id: $id);
        $table = $db->quoteName(OutboundFeed::DELIVERIES);
        $dead = $db->quote(OutboundDelivery::STATE_DEAD);
        $db->transactionStart(true);

        try {
            $ids = array_map('intval', $db->setQuery(
                'SELECT ' . $db->quoteName('id') . ' FROM ' . $table
                . ' WHERE ' . $db->quoteName('consumer_id') . ' = ' . $id . ' AND ' . $db->quoteName('state') . ' = ' . $dead
                . ' ORDER BY ' . $db->quoteName('id') . ' LIMIT ' . self::RETRY_BATCH . ' FOR UPDATE',
            )->loadColumn() ?: []);
            $put = self::putBack(db: $db, ids: $ids);

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        $more = \count($ids) === self::RETRY_BATCH && (bool) $db->setQuery(
            'SELECT 1 FROM ' . $table . ' WHERE ' . $db->quoteName('consumer_id') . ' = ' . $id . ' AND ' . $db->quoteName('state') . ' = ' . $dead,
            0,
            1,
        )->loadResult();

        self::syncNotice(consumerId: $id);

        return $put + ['more' => $more];
    }

    /**
     * Try one change again now, from its row: a change given up is put back in the queue as Retry puts back a
     * consumer's ({@see self::putBack()}, its attempts reset, discarded instead when it is overtaken); a change that
     * waits out a backoff or a hold is made due now, its attempts kept, with the later changes of its order that wait
     * with it. A change in any other state is left as it is.
     *
     * @param int $rowId The delivery row.
     *
     * @return array{outcome: string, consumer: int} One of self::ROW_BACK, ROW_OVERTAKEN, ROW_DUE or ROW_NOT_WAITING,
     *                                               and the row's consumer.
     *
     * @throws DomainException When there is no such row.
     *
     * @since  3.0.0
     */
    public static function retryRow(int $rowId): array
    {
        $db = self::db();
        $table = $db->quoteName(OutboundFeed::DELIVERIES);
        $db->transactionStart(true);

        try {
            $row = $db->setQuery(
                'SELECT ' . implode(', ', $db->quoteName(['id', 'consumer_id', 'topic', 'subject_id', 'state'])) . ', '
                . $db->quoteName('next_attempt_at') . ' > UTC_TIMESTAMP(6) AS ' . $db->quoteName('waits')
                . ' FROM ' . $table . ' WHERE ' . $db->quoteName('id') . ' = ' . $rowId . ' FOR UPDATE',
            )->loadObject();

            if ($row === null) {
                throw new DomainException('No delivery row #' . $rowId . '.');
            }

            $outcome = self::ROW_NOT_WAITING;

            if ((string) $row->state === OutboundDelivery::STATE_DEAD) {
                $outcome = self::putBack(db: $db, ids: [$rowId])['back'] === 1 ? self::ROW_BACK : self::ROW_OVERTAKEN;
            } elseif ((string) $row->state === OutboundDelivery::STATE_PENDING && (int) $row->waits === 1) {
                $db->setQuery('UPDATE ' . $table . ' SET ' . $db->quoteName('next_attempt_at') . ' = NULL WHERE ' . $db->quoteName('id') . ' = ' . $rowId)->execute();

                // The order's later changes waited to the same moment: they are due with it, and go after it.
                if (\in_array((string) $row->topic, OutboundTopics::ORDERS, true)) {
                    $db->setQuery(
                        'UPDATE ' . $table . ' SET ' . $db->quoteName('next_attempt_at') . ' = NULL'
                        . ' WHERE ' . $db->quoteName('consumer_id') . ' = ' . (int) $row->consumer_id
                        . ' AND ' . $db->quoteName('subject_id') . ' = ' . (int) $row->subject_id
                        . ' AND ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_PENDING)
                        . ' AND ' . $db->quoteName('id') . ' > ' . $rowId
                        . ' AND ' . $db->quoteName('topic') . ' IN (' . implode(', ', array_map([$db, 'quote'], OutboundTopics::ORDERS)) . ')',
                    )->execute();
                }

                $outcome = self::ROW_DUE;
            }

            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }

        self::syncNotice(consumerId: (int) $row->consumer_id);

        return ['outcome' => $outcome, 'consumer' => (int) $row->consumer_id];
    }

    /**
     * Put changes given up back in the queue, inside the caller's transaction, with their rows locked: their attempts
     * reset, due at once. A stock or price change whose unit already waits again is covered by the waiting one and is
     * discarded instead, and of several changes given up for one unit among them the oldest is put back and the others
     * are discarded, as one waiting change tells the unit's value when it is sent. An order's change is discarded when
     * a later change of the order was delivered since, so an older state never arrives after a newer one. Four
     * statements over the rows: the changes covered by a waiting one discarded, the later changes of a unit discarded,
     * the order's changes overtaken discarded, the rest put back.
     *
     * @param DatabaseDriver $db The connection, in a transaction.
     * @param list<int> $ids The rows, each given up.
     *
     * @return array{back: int, overtaken: int} The changes put back, and the ones discarded as overtaken.
     *
     * @since  3.0.0
     */
    private static function putBack(DatabaseDriver $db, array $ids): array
    {
        if ($ids === []) {
            return ['back' => 0, 'overtaken' => 0];
        }

        $table = $db->quoteName(OutboundFeed::DELIVERIES);
        $dead = $db->quote(OutboundDelivery::STATE_DEAD);
        $discarded = $db->quote(OutboundDelivery::STATE_DISCARDED);
        $reason = $db->quote('COM_ALFA_OUTBOUND_REASON_OVERTAKEN');
        $merged = implode(', ', array_map([$db, 'quote'], OutboundTopics::MERGED));
        $orders = implode(', ', array_map([$db, 'quote'], OutboundTopics::ORDERS));
        $list = implode(',', array_map('intval', $ids));
        $batch = $db->quoteName('d.id') . ' IN (' . $list . ') AND ' . $db->quoteName('d.state') . ' = ' . $dead;
        $sameUnit = implode(' AND ', array_map(
            static fn (string $column): string => $db->quoteName('o.' . $column) . ' = ' . $db->quoteName('d.' . $column),
            ['consumer_id', 'topic', 'subject_id', 'unit_id'],
        ));
        $overtaken = 0;

        // A stock or price change whose unit waits again: the waiting change tells the unit's value.
        $db->setQuery(
            'UPDATE ' . $table . ' AS ' . $db->quoteName('d') . ' INNER JOIN ' . $table . ' AS ' . $db->quoteName('o')
            . ' ON ' . $sameUnit . ' AND ' . $db->quoteName('o.pending') . ' = 1'
            . ' SET ' . $db->quoteName('d.state') . ' = ' . $discarded . ', ' . $db->quoteName('d.last_error') . ' = ' . $reason
            . ' WHERE ' . $batch . ' AND ' . $db->quoteName('d.topic') . ' IN (' . $merged . ')',
        )->execute();
        $overtaken += (int) $db->getAffectedRows();

        // A later stock or price change of a unit with an older one given up among the rows: the older one is put back.
        $db->setQuery(
            'UPDATE ' . $table . ' AS ' . $db->quoteName('d') . ' INNER JOIN ' . $table . ' AS ' . $db->quoteName('o')
            . ' ON ' . $sameUnit . ' AND ' . $db->quoteName('o.state') . ' = ' . $dead . ' AND ' . $db->quoteName('o.id') . ' < ' . $db->quoteName('d.id')
            . ' AND ' . $db->quoteName('o.id') . ' IN (' . $list . ')'
            . ' SET ' . $db->quoteName('d.state') . ' = ' . $discarded . ', ' . $db->quoteName('d.last_error') . ' = ' . $reason
            . ' WHERE ' . $batch . ' AND ' . $db->quoteName('d.topic') . ' IN (' . $merged . ')',
        )->execute();
        $overtaken += (int) $db->getAffectedRows();

        // An order's change overtaken: a later change of the same order was delivered since, so an older state must not
        // arrive after a newer one.
        $db->setQuery(
            'UPDATE ' . $table . ' AS ' . $db->quoteName('d') . ' INNER JOIN ' . $table . ' AS ' . $db->quoteName('o')
            . ' ON ' . $db->quoteName('o.consumer_id') . ' = ' . $db->quoteName('d.consumer_id') . ' AND ' . $db->quoteName('o.subject_id') . ' = ' . $db->quoteName('d.subject_id')
            . ' AND ' . $db->quoteName('o.topic') . ' IN (' . $orders . ') AND ' . $db->quoteName('o.state') . ' = ' . $db->quote(OutboundDelivery::STATE_SENT)
            . ' AND ' . $db->quoteName('o.id') . ' > ' . $db->quoteName('d.id')
            . ' SET ' . $db->quoteName('d.state') . ' = ' . $discarded . ', ' . $db->quoteName('d.last_error') . ' = ' . $reason
            . ' WHERE ' . $batch . ' AND ' . $db->quoteName('d.topic') . ' IN (' . $orders . ')',
        )->execute();
        $overtaken += (int) $db->getAffectedRows();

        $db->setQuery(
            'UPDATE ' . $table . ' AS ' . $db->quoteName('d')
            . ' SET ' . $db->quoteName('d.state') . ' = ' . $db->quote(OutboundDelivery::STATE_PENDING)
            . ', ' . $db->quoteName('d.pending') . ' = CASE WHEN ' . $db->quoteName('d.topic') . ' IN (' . $merged . ') THEN 1 ELSE NULL END'
            . ', ' . $db->quoteName('d.attempts') . ' = 0, ' . $db->quoteName('d.next_attempt_at') . ' = NULL, '
            . $db->quoteName('d.dead_at') . ' = NULL, ' . $db->quoteName('d.last_error') . ' = ' . $db->quote('')
            . ' WHERE ' . $batch,
        )->execute();

        return ['back' => (int) $db->getAffectedRows(), 'overtaken' => $overtaken];
    }

    /**
     * Discard a consumer's waiting changes of topics it no longer takes: never sent, no longer counted, the reason kept.
     *
     * @param int $id The consumer.
     * @param list<string> $topics The topics dropped.
     *
     * @return int The changes discarded.
     *
     * @since  3.0.0
     */
    public static function discardTopics(int $id, array $topics): int
    {
        $topics = array_values(array_filter($topics, [OutboundTopics::class, 'known']));

        if ($topics === []) {
            return 0;
        }

        $db = self::db();
        $db->setQuery(
            $db->getQuery(true)->update($db->quoteName(OutboundFeed::DELIVERIES))
                ->set($db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_DISCARDED))
                ->set($db->quoteName('pending') . ' = NULL')
                ->set($db->quoteName('dead_at') . ' = UTC_TIMESTAMP(6)')
                ->set($db->quoteName('last_error') . ' = ' . $db->quote('COM_ALFA_OUTBOUND_REASON_TOPIC_DROPPED'))
                ->where($db->quoteName('consumer_id') . ' = ' . $id)
                ->where($db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_PENDING))
                ->whereIn($db->quoteName('topic'), $topics, ParameterType::STRING),
        )->execute();

        return (int) $db->getAffectedRows();
    }

    /**
     * Discard a consumer's changes given up: never sent, no longer counted, removed with the other settled rows.
     *
     * @param int $id The consumer.
     *
     * @return int The changes discarded.
     *
     * @throws DomainException When there is no such consumer.
     *
     * @since  3.0.0
     */
    public static function discardDead(int $id): int
    {
        $db = self::db();
        self::existing(id: $id);
        $db->setQuery(
            'UPDATE ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' SET ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_DISCARDED)
            . ' WHERE ' . $db->quoteName('consumer_id') . ' = ' . $id . ' AND ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_DEAD),
        )->execute();
        $discarded = (int) $db->getAffectedRows();
        self::syncNotice(consumerId: $id);

        return $discarded;
    }

    /**
     * How many deliveries wait (state of work waiting) and how many were given up (attention), for the Tools card; the
     * other states of work count zero here: the finished are not read, and a row being sent counts as waiting.
     *
     * @return array<string, int> By state of work ({@see TaskStaff::WORK_STATES}).
     *
     * @since  3.0.0
     */
    public static function deliveryCounts(): array
    {
        $db = self::db();
        $counts = array_fill_keys(TaskStaff::WORK_STATES, 0);
        $states = [OutboundDelivery::STATE_PENDING => TaskStaff::WORK_WAITING, OutboundDelivery::STATE_DEAD => TaskStaff::WORK_ATTENTION];

        // The waiting and the given up only, read through the state index, as the card of who is told reads them; the
        // finished are not counted here, and a waiting row's job being sent is the row's own display.
        foreach ($db->setQuery(
            'SELECT ' . $db->quoteName('state') . ', COUNT(*) AS ' . $db->quoteName('n') . ' FROM ' . $db->quoteName(OutboundFeed::DELIVERIES)
            . ' WHERE ' . $db->quoteName('state') . ' IN (' . implode(', ', array_map([$db, 'quote'], array_keys($states))) . ') GROUP BY ' . $db->quoteName('state'),
        )->loadAssocList() ?: [] as $count) {
            $counts[$states[(string) $count['state']]] = (int) $count['n'];
        }

        return $counts;
    }

    /**
     * SQL that names a delivery's state of work ({@see TaskStaff::WORK_STATES}): running while it waits and its
     * consumer's delivery job runs now, waiting, attention when given up, finished when taken, discarded or of a plugin
     * that takes none.
     *
     * @param DatabaseInterface $db The connection.
     * @param string $alias The deliveries table's alias in the query.
     *
     * @since  3.0.0
     */
    public static function workSql(DatabaseInterface $db, string $alias): string
    {
        $state = $db->quoteName($alias . '.state');
        $running = 'EXISTS (SELECT 1 FROM ' . $db->quoteName(Tasks::TABLE, 'j') . ' WHERE ' . $db->quoteName('j.type') . ' = ' . $db->quote(Tasks::TYPE_JOB)
            . ' AND ' . $db->quoteName('j.state') . ' = ' . $db->quote(Tasks::STATE_RUNNING)
            . ' AND ' . $db->quoteName('j.scope_key') . ' = CONCAT(' . $db->quote(OutboundDeliveryJob::NAME . ':') . ', ' . $db->quoteName($alias . '.consumer_id') . '))';

        return 'CASE WHEN ' . $state . ' = ' . $db->quote(OutboundDelivery::STATE_PENDING) . ' THEN IF(' . $running . ', ' . $db->quote(TaskStaff::WORK_RUNNING) . ', ' . $db->quote(TaskStaff::WORK_WAITING) . ')'
            . ' WHEN ' . $state . ' = ' . $db->quote(OutboundDelivery::STATE_DEAD) . ' THEN ' . $db->quote(TaskStaff::WORK_ATTENTION)
            . ' ELSE ' . $db->quote(TaskStaff::WORK_FINISHED) . ' END';
    }

    /**
     * Delete finished deliveries: the rows named that were taken, discarded, or are of a plugin that takes none. A row
     * in any other state is kept and counted.
     *
     * @param list<int> $ids The rows.
     *
     * @return array{deleted: int, kept: int}
     *
     * @since  3.0.0
     */
    public static function deleteFinished(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return ['deleted' => 0, 'kept' => 0];
        }

        $db = self::db();
        $db->setQuery(
            $db->getQuery(true)
                ->delete($db->quoteName(OutboundFeed::DELIVERIES))
                ->whereIn($db->quoteName('id'), $ids)
                ->whereIn($db->quoteName('state'), [OutboundDelivery::STATE_SENT, OutboundDelivery::STATE_DISCARDED, OutboundDelivery::STATE_NO_CONSUMER], ParameterType::STRING),
        )->execute();
        $deleted = $db->getAffectedRows();

        return ['deleted' => $deleted, 'kept' => \count($ids) - $deleted];
    }

    /**
     * Pause or resume a consumer: paused, nothing new is queued for it and nothing waiting is sent or lost.
     *
     * @param int $id The consumer.
     * @param bool $delivering True to resume, false to pause.
     *
     * @throws DomainException When there is no such consumer.
     *
     * @since  3.0.0
     */
    public static function setDelivering(int $id, bool $delivering): void
    {
        $db = self::db();
        self::existing(id: $id);
        $db->setQuery(
            'UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('state') . ' = ' . ($delivering ? 1 : 0)
            . ', ' . $db->quoteName('modified') . ' = UTC_TIMESTAMP() WHERE ' . $db->quoteName('id') . ' = ' . $id,
        )->execute();
        OutboundFeed::forget();
    }

    /**
     * Note a consumer's last attempt, what it answered and how long it took.
     *
     * @param int $id The consumer.
     * @param bool $ok Whether it was taken.
     * @param string $result The answer, or why it failed.
     * @param int|null $took Milliseconds the request or the hand-over took; null when nothing was sent.
     *
     * @since  3.0.0
     */
    public static function noteAttempt(int $id, bool $ok, string $result, ?int $took): void
    {
        $db = self::db();
        $result = substr($result, 0, 500);
        $db->setQuery(
            $db->getQuery(true)->setQuery(
                'UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('last_attempt_at') . ' = UTC_TIMESTAMP(6), '
                . $db->quoteName('last_ok') . ' = ' . ($ok ? 1 : 0) . ', ' . $db->quoteName('last_result') . ' = :result, '
                . $db->quoteName('last_duration_ms') . ' = ' . ($took === null ? 'NULL' : max(0, $took)) . ' WHERE ' . $db->quoteName('id') . ' = ' . $id,
            )->bind(':result', $result),
        )->execute();
    }

    /**
     * Keep a webhook's new secret, sealed. With the overlap (a planned change), the secret it replaces keeps signing
     * alongside it for {@see WebhookSignature::OVERLAP_HOURS} hours, so the receiver can switch without losing a request,
     * provided it can still sign: kept sealed, and opened by the site's own secret (one the site can no longer open, after
     * its own secret changed, would stop every request of the overlap). A secret replaced again within the overlap drops
     * the oldest, so at most two sign. Without the overlap (a webhook just made, or a secret that may have leaked), no
     * previous secret is kept: the one replaced, and any still signing from before, stop at once.
     *
     * @param int $id The webhook.
     * @param string $kept The new secret, sealed ({@see WebhookSecretVault::seal()}).
     * @param bool $overlap Whether the secret it replaces keeps signing for the overlap.
     *
     * @return bool Whether the secret replaced keeps signing for the overlap.
     *
     * @since  3.0.0
     */
    public static function replaceSecret(int $id, string $kept, bool $overlap): bool
    {
        $db = self::db();
        $current = (string) $db->setQuery(
            'SELECT ' . $db->quoteName('secret') . ' FROM ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' WHERE ' . $db->quoteName('id') . ' = ' . $id,
        )->loadResult();
        $keeps = false;

        if ($overlap && WebhookSecretVault::isSealed(kept: $current)) {
            try {
                WebhookSecretVault::open(kept: $current);
                $keeps = true;
            } catch (WebhookSecretUnavailable) {
                $keeps = false;
            }
        }

        $previous = $keeps ? $current : '';
        $db->setQuery(
            $db->getQuery(true)->setQuery(
                'UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET '
                . $db->quoteName('previous_secret') . ' = :previous, '
                . $db->quoteName('previous_until') . ' = ' . ($keeps ? 'UTC_TIMESTAMP(6) + INTERVAL ' . WebhookSignature::OVERLAP_HOURS . ' HOUR' : 'NULL') . ', '
                . $db->quoteName('secret') . ' = :kept WHERE ' . $db->quoteName('id') . ' = ' . $id,
            )->bind(':previous', $previous)->bind(':kept', $kept),
        )->execute();

        return $keeps;
    }

    /**
     * Whether a webhook's previous secret still signs alongside its secret: one is kept and its overlap has not ended.
     *
     * @param object $consumer The webhook's row.
     *
     * @since  3.0.0
     */
    public static function overlaps(object $consumer): bool
    {
        $until = (string) ($consumer->previous_until ?? '');

        return (string) ($consumer->previous_secret ?? '') !== '' && $until !== ''
            && new DateTimeImmutable($until, new DateTimeZone('UTC')) > new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /**
     * Stop a webhook's replaced secret before its overlap ends, when it may have leaked after all: from the next request
     * only the secret signs.
     *
     * @param int $id The webhook.
     *
     * @return bool Whether a replaced secret was still signing and is stopped.
     *
     * @since  3.0.0
     */
    public static function endOverlap(int $id): bool
    {
        $db = self::db();
        $db->setQuery(
            'UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('previous_secret') . ' = ' . $db->quote('')
            . ', ' . $db->quoteName('previous_until') . ' = NULL WHERE ' . $db->quoteName('id') . ' = ' . $id
            . ' AND ' . $db->quoteName('previous_secret') . ' <> ' . $db->quote('') . ' AND ' . $db->quoteName('previous_until') . ' > UTC_TIMESTAMP(6)',
        )->execute();

        return $db->getAffectedRows() > 0;
    }

    /**
     * Forget the previous secrets whose overlap has ended: what the runner's retention pass does, one statement.
     *
     * @since  3.0.0
     */
    public static function forgetPreviousSecrets(): void
    {
        $db = self::db();
        $db->setQuery(
            'UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('previous_secret') . ' = ' . $db->quote('')
            . ', ' . $db->quoteName('previous_until') . ' = NULL WHERE ' . $db->quoteName('previous_until') . ' <= UTC_TIMESTAMP(6)',
        )->execute();
    }

    /**
     * Mark a webhook with the redirect its address answered: nothing is sent to it until staff save it or a test is
     * taken ({@see self::clearFault()}), and a notice names the status and the Location, which is never followed.
     *
     * @param int $id The webhook.
     * @param int $status The 3xx status.
     * @param string $location The Location the answer named, '' when none.
     *
     * @since  3.0.0
     */
    public static function noteFault(int $id, int $status, string $location): void
    {
        $db = self::db();
        $location = substr($location, 0, 2048);
        $db->setQuery(
            $db->getQuery(true)->setQuery(
                'UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('fault_status') . ' = ' . $status
                . ', ' . $db->quoteName('fault_location') . ' = :location WHERE ' . $db->quoteName('id') . ' = ' . $id,
            )->bind(':location', $location),
        )->execute();

        try {
            $name = (string) (self::find(id: $id)->name ?? '');
            NotificationHelper::push(
                self::FAULT_NOTICE . $id,
                NotificationText::of('COM_ALFA_NOTIFY_OUTBOUND_FAULT_TITLE', $name),
                [
                    'group' => NotificationHelper::GROUP_GENERAL,
                    'severity' => 'warning',
                    'message' => NotificationText::of('COM_ALFA_NOTIFY_OUTBOUND_FAULT_MSG', $name, $status, $location !== '' ? $location : '-'),
                    'dismissible' => false,
                    'url' => self::URL,
                    'view' => ['action' => 'alfa.tools', 'asset' => 'com_alfa'],
                    'link' => ['action' => 'alfa.tools', 'asset' => 'com_alfa'],
                ],
            );
        } catch (Throwable $e) {
            Log::add('Outgoing notifications: the notice of webhook #' . $id . '\'s address could not be raised: ' . ErrorText::of($e), Log::WARNING, OutboundFeed::LOG);
        }
    }

    /**
     * Clear a webhook's redirect fault, when staff save it or a test is taken: its waiting changes are sent again.
     *
     * @param int $id The webhook.
     *
     * @since  3.0.0
     */
    public static function clearFault(int $id): void
    {
        $db = self::db();
        $db->setQuery(
            'UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('fault_status') . ' = NULL, '
            . $db->quoteName('fault_location') . ' = ' . $db->quote('') . ' WHERE ' . $db->quoteName('id') . ' = ' . $id
            . ' AND ' . $db->quoteName('fault_status') . ' IS NOT NULL',
        )->execute();

        try {
            if (NotificationHelper::isOpen(dedupKey: self::FAULT_NOTICE . $id)) {
                NotificationHelper::clear(dedupKey: self::FAULT_NOTICE . $id);
            }
        } catch (Throwable $e) {
            Log::add('Outgoing notifications: the notice of webhook #' . $id . '\'s address could not be cleared: ' . ErrorText::of($e), Log::WARNING, OutboundFeed::LOG);
        }
    }

    /**
     * Lower a webhook's batch size, as a 413 asks: never raised here, and never below one change.
     *
     * @param int $id The consumer.
     * @param int $size The most changes a request carries from now on.
     *
     * @since  3.0.0
     */
    public static function lowerBatch(int $id, int $size): void
    {
        $db = self::db();
        $size = max(1, $size);
        $db->setQuery(
            'UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('batch_size') . ' = ' . $size
            . ' WHERE ' . $db->quoteName('id') . ' = ' . $id . ' AND ' . $db->quoteName('batch_size') . ' > ' . $size,
        )->execute();
    }

    /**
     * The notice of a consumer's changes given up: raised, or brought up to date, while any stands; cleared when none
     * does. Never breaks the caller.
     *
     * @param int $consumerId The consumer.
     *
     * @since  3.0.0
     */
    public static function syncNotice(int $consumerId): void
    {
        try {
            $db = self::db();
            $consumer = self::find(id: $consumerId);
            $dead = $consumer === null ? 0 : (int) $db->setQuery(
                'SELECT COUNT(*) FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE ' . $db->quoteName('consumer_id') . ' = ' . $consumerId
                . ' AND ' . $db->quoteName('state') . ' = ' . $db->quote(OutboundDelivery::STATE_DEAD),
            )->loadResult();
            $key = self::NOTICE . $consumerId;

            if ($dead === 0) {
                if (NotificationHelper::isOpen(dedupKey: $key)) {
                    NotificationHelper::clear(dedupKey: $key);
                }

                return;
            }

            NotificationHelper::push(
                $key,
                NotificationText::of('COM_ALFA_NOTIFY_OUTBOUND_DEAD_TITLE', (string) $consumer->name, $dead),
                [
                    'group' => NotificationHelper::GROUP_GENERAL,
                    'severity' => 'warning',
                    'message' => NotificationText::of('COM_ALFA_NOTIFY_OUTBOUND_DEAD_MSG', (string) $consumer->name, $dead),
                    'dismissible' => false,
                    'url' => self::URL,
                    'view' => ['action' => 'alfa.tools', 'asset' => 'com_alfa'],
                    'link' => ['action' => 'alfa.tools', 'asset' => 'com_alfa'],
                ],
            );
        } catch (Throwable $e) {
            Log::add('Outgoing notifications: the notice of consumer #' . $consumerId . ' could not be brought up to date: ' . ErrorText::of($e), Log::WARNING, OutboundFeed::LOG);
        }
    }

    /**
     * Send a webhook one test change (topic ping), signed as every request, and note what it answered.
     *
     * @param int $id The webhook.
     * @param OutboundDelivery $delivery The delivery that posts it.
     *
     * @return array{ok: bool, result: string} Whether a 2xx came back, and the answer or the refusal (a language key
     *                                         for a refused address or a secret that cannot be opened, the class of
     *                                         anything else that stopped it, which the log names).
     *
     * @throws DomainException When there is no such webhook.
     *
     * @since  3.0.0
     */
    public static function sendTest(int $id, OutboundDelivery $delivery = new OutboundDelivery()): array
    {
        $consumer = self::existing(id: $id);

        if ((string) $consumer->kind !== self::KIND_WEBHOOK) {
            throw new DomainException('Only a webhook is sent a test.');
        }

        $body = OutboundDelivery::body(changes: [['id' => 0, 'topic' => OutboundTopics::PING, 'occurred_at' => gmdate('Y-m-d\TH:i:s.000000\Z')]]);
        $took = null;

        try {
            $started = hrtime(true);
            $answer = $delivery->post(consumer: $consumer, body: $body, deliveryId: 'test');
            $took = (int) intdiv(hrtime(true) - $started, 1000000);
            $ok = $answer['status'] >= 200 && $answer['status'] < 300;
            $location = (string) ($answer['location'] ?? '');
            $result = match (true) {
                $answer['status'] === 0 => 'No answer: ' . $answer['error'],
                $answer['status'] >= 300 && $answer['status'] < 400 => 'HTTP ' . $answer['status'] . ($location !== '' ? ' to ' . $location : ''),
                default => 'HTTP ' . $answer['status'] . ($ok || $answer['body'] === '' ? '' : ': ' . $answer['body']),
            };
        } catch (OutboundAddressRefused | WebhookSecretUnavailable $e) {
            $ok = false;
            $result = $e->reason;
        } catch (Throwable $e) {
            // The test is a call to another system: whatever stopped it is said and logged, never a broken screen.
            Log::add('Outgoing notifications: the test of webhook #' . $id . ' could not be posted: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, OutboundFeed::LOG);
            $ok = false;
            $result = $e::class;
        }

        self::noteAttempt(id: $id, ok: $ok, result: $result, took: $took);

        // A test the address took: whatever redirect it answered before is mended, and its waiting changes go again.
        if ($ok) {
            self::clearFault(id: $id);
        }

        return ['ok' => $ok, 'result' => $result];
    }

    /**
     * Remove consumers and everything they are owed: the Webhooks screen's delete.
     *
     * @param int[] $ids The consumers.
     *
     * @since  3.0.0
     */
    public static function removeDeliveries(array $ids): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));

        if ($ids === []) {
            return;
        }

        $db = self::db();
        $db->setQuery('DELETE FROM ' . $db->quoteName(OutboundFeed::DELIVERIES) . ' WHERE ' . $db->quoteName('consumer_id') . ' IN (' . implode(',', $ids) . ')')->execute();

        foreach ($ids as $id) {
            if (NotificationHelper::isOpen(dedupKey: self::NOTICE . $id)) {
                NotificationHelper::clear(dedupKey: self::NOTICE . $id);
            }
        }

        OutboundFeed::forget();
    }

    /**
     * Keep the rows of the alfa plugins among some extensions in step with them: an enabled plugin that names topics
     * ({@see OutboundTopicsEvent}) has a row with those topics (made delivering, or its topics brought up to date), a
     * disabled one has its row paused, one that names none has no row (removed with what it was owed). Never breaks
     * the caller: a failure is logged.
     *
     * @param int[] $extensionIds Extension ids saved, enabled or disabled.
     *
     * @since  3.0.0
     */
    public static function followPlugins(array $extensionIds): void
    {
        $extensionIds = array_values(array_filter(array_map('intval', $extensionIds), static fn (int $id): bool => $id > 0));

        if ($extensionIds === []) {
            return;
        }

        try {
            $db = self::db();
            $plugins = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['folder', 'element', 'name', 'enabled']))
                    ->from($db->quoteName('#__extensions'))
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote('alfa'))
                    ->whereIn($db->quoteName('extension_id'), $extensionIds),
            )->loadObjectList() ?: [];

            foreach ($plugins as $plugin) {
                self::follow(db: $db, plugin: PluginId::from(group: 'alfa', element: (string) $plugin->element), name: (string) $plugin->name, enabled: (int) $plugin->enabled === 1);
            }
        } catch (Throwable $e) {
            Log::add('Outgoing notifications: the consumers of the saved plugins could not be kept in step: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, OutboundFeed::LOG);
        }
    }

    /**
     * Remove the rows of plugin consumers whose plugin is no longer installed, with what they were owed. Never breaks
     * the caller.
     *
     * @since  3.0.0
     */
    public static function forgetMissingPlugins(): void
    {
        try {
            $db = self::db();
            $gone = $db->setQuery(
                'SELECT ' . $db->quoteName('c.id') . ' FROM ' . $db->quoteName(OutboundFeed::CONSUMERS, 'c')
                . ' WHERE ' . $db->quoteName('c.kind') . ' = ' . $db->quote(self::KIND_PLUGIN)
                . ' AND NOT EXISTS (SELECT 1 FROM ' . $db->quoteName('#__extensions', 'e') . ' WHERE ' . $db->quoteName('e.type') . ' = ' . $db->quote('plugin')
                . ' AND CONCAT(' . $db->quoteName('e.folder') . ', ' . $db->quote('.') . ', ' . $db->quoteName('e.element') . ') = ' . $db->quoteName('c.plugin') . ')',
            )->loadColumn() ?: [];

            if ($gone !== []) {
                self::removeDeliveries(ids: $gone);
                $db->setQuery('DELETE FROM ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' WHERE ' . $db->quoteName('id') . ' IN (' . implode(',', array_map('intval', $gone)) . ')')->execute();
            }
        } catch (Throwable $e) {
            Log::add('Outgoing notifications: the consumers of removed plugins could not be removed: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, OutboundFeed::LOG);
        }
    }

    /**
     * One plugin's row in step with it.
     *
     * @param DatabaseDriver $db The connection.
     * @param PluginId $plugin The plugin.
     * @param string $name Its name, as staff read it.
     * @param bool $enabled Whether it is enabled.
     *
     * @since  3.0.0
     */
    private static function follow(DatabaseDriver $db, PluginId $plugin, string $name, bool $enabled): void
    {
        $key = (string) $plugin;
        $row = $db->setQuery(
            $db->getQuery(true)->select($db->quoteName(['id', 'state', 'topics']))->from($db->quoteName(OutboundFeed::CONSUMERS))
                ->where($db->quoteName('plugin') . ' = :plugin')->bind(':plugin', $key),
        )->loadObject();

        if (!$enabled) {
            if ($row !== null && (int) $row->state === 1) {
                self::setDelivering(id: (int) $row->id, delivering: false);
            }

            return;
        }

        $topics = self::topicsOf(plugin: $plugin);

        if ($topics === null) {
            return;
        }

        if ($topics === []) {
            if ($row !== null) {
                self::removeDeliveries(ids: [(int) $row->id]);
                $db->setQuery('DELETE FROM ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' WHERE ' . $db->quoteName('id') . ' = ' . (int) $row->id)->execute();
            }

            return;
        }

        $list = implode(',', $topics);
        $kind = self::KIND_PLUGIN;

        if ($row === null) {
            $db->setQuery(
                $db->getQuery(true)->setQuery(
                    'INSERT INTO ' . $db->quoteName(OutboundFeed::CONSUMERS)
                    . ' (' . implode(', ', $db->quoteName(['kind', 'plugin', 'name', 'topics', 'state', 'created', 'modified'])) . ')'
                    . ' VALUES (:kind, :plugin, :name, :topics, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
                )->bind(':kind', $kind)->bind(':plugin', $key)->bind(':name', $name)->bind(':topics', $list),
            )->execute();
        } else {
            $db->setQuery(
                $db->getQuery(true)->setQuery(
                    'UPDATE ' . $db->quoteName(OutboundFeed::CONSUMERS) . ' SET ' . $db->quoteName('topics') . ' = :topics, ' . $db->quoteName('name') . ' = :name, '
                    . $db->quoteName('state') . ' = 1, ' . $db->quoteName('modified') . ' = UTC_TIMESTAMP() WHERE ' . $db->quoteName('id') . ' = ' . (int) $row->id,
                )->bind(':topics', $list)->bind(':name', $name),
            )->execute();
            // The changes waiting for a topic the plugin no longer names are not sent.
            self::discardTopics(id: (int) $row->id, topics: array_values(array_diff(OutboundTopics::parse(topics: (string) $row->topics), $topics)));
        }

        OutboundFeed::forget();
    }

    /**
     * The topics a plugin names, booted alone: an empty list when it does not consume changes, null when it could not
     * be asked (its row is left as it is, logged).
     *
     * @param PluginId $plugin The plugin.
     *
     * @return string[]|null
     *
     * @since  3.0.0
     */
    private static function topicsOf(PluginId $plugin): ?array
    {
        $helper = AlfaPluginHelper::get();

        try {
            $loaded = $helper->bootSingle($plugin);

            if (!$helper->declares($loaded, OutboundTopicsEvent::NAME)) {
                return [];
            }

            $event = new OutboundTopicsEvent();
            $helper->dispatchTo($loaded, $event);

            return $event->getTopics();
        } catch (PluginUnavailable $e) {
            Log::add('Outgoing notifications: the plugin ' . $plugin . ' could not be asked its topics: ' . ErrorText::of($e), Log::WARNING, OutboundFeed::LOG);
        } catch (Throwable $e) {
            Log::add('Outgoing notifications: the plugin ' . $plugin . ' failed when asked its topics: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, OutboundFeed::LOG);
        }

        return null;
    }

    /**
     * A consumer's row, refused when there is none.
     *
     * @param int $id The consumer.
     *
     * @throws DomainException When there is no such consumer.
     *
     * @since  3.0.0
     */
    private static function existing(int $id): object
    {
        $consumer = self::find(id: $id);

        if ($consumer === null) {
            throw new DomainException('There is no consumer ' . $id . '.');
        }

        return $consumer;
    }
}

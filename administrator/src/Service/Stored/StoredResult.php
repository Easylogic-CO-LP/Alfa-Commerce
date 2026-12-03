<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Stored;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\BackgroundWork;
use Alfa\Component\Alfa\Administrator\Background\Enqueued;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\KeyedColumn;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Plugin\JoomlaPluginLayer;
use Alfa\Component\Alfa\Administrator\Plugin\PluginId;
use Alfa\Component\Alfa\Administrator\Service\Task\DueRead;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskDocument;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Alfa\Component\Alfa\Administrator\Service\Task\WorkDeclarations;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\ParameterType;
use Throwable;

/**
 * A stored result: what a shop-wide check or reading last found, kept in #__alfa_meta beside the shop's other facts,
 * and the only thing its page, its dashboard tile and its bell notice read. Its job computes it in bounded steps
 * ({@see StoredResultJob}) and keeps it here at its last step; nothing is computed while a page is served.
 *
 * The rows: one holds the summary (the moment the run began and judged the data at, when it finished, each section's
 * count, where each section's finding rows are kept, and what else the result says); the finding rows of a section are
 * kept in pieces of at most PIECE_ROWS rows (`<key>.rows.<section>.<n>`), so a page of them reads one or two pieces and
 * never the whole list. While a run is on, its rows gather beside them (`<key>.next.<section>.<n>`) and take their
 * place, with the summary, in one transaction at its end: the previous complete result stays readable throughout, and a
 * reader meets the previous result or the new one, never a mix. The job's own result (#__alfa_tasks.result) holds the
 * counts and one sentence, never a list.
 *
 * Out of date: a change of what the result was read from marks it with one write of the moment (markStale()), and the
 * result is out of date while that moment is at or after the moment its run began, since every step of the run judges
 * the data as of the run's start and a change during the run is not in what it kept. A result may also read that it is
 * out of date from the shop's own journals ({@see self::outOfDateSince()}), so a busy path writes nothing for it.
 *
 * The state is read from here and from the job's own rows: never run, running (the job waiting or running, with its
 * progress), complete, failed (the last run failed after the last complete one, with its reason) or out of date; and
 * when the schedule runs it next. What there is to act on ({@see self::attention()}) is judged from that state alone:
 * the one rule its dashboard tile and its bell notice follow.
 *
 * A plugin keeps a result of its own the same way: a subclass names its rows' prefix in key(), beginning with the
 * plugin's element, its job in handler(), declared in the plugin's onAlfaDeclareWork, and the plugin in owner(); the
 * job's last step keeps the result with store(). A Dashboard tile reads it
 * ({@see \Alfa\Component\Alfa\Administrator\Card\AttentionTile::reads()}).
 *
 * @api CONTRACT: a plugin extends it to keep a result of its own, which its Dashboard tile reads.
 *
 * @since  2.3.0
 */
abstract class StoredResult
{
    /** @since 2.3.0 */
    public const STATE_NEVER = 'never';

    /** @since 2.3.0 */
    public const STATE_RUNNING = 'running';

    /** @since 2.3.0 */
    public const STATE_COMPLETE = 'complete';

    /** @since 2.3.0 */
    public const STATE_FAILED = 'failed';

    /** @since 2.3.0 */
    public const STATE_STALE = 'stale';

    /**
     * The most finding rows one stored piece holds: a work bound of the reader, who reads the pieces a page covers.
     *
     * @since  2.3.0
     */
    public const PIECE_ROWS = 500;

    /**
     * @since  2.3.0
     */
    protected readonly DatabaseDriver $db;

    /**
     * @param DatabaseDriver|null $db The connection; the site's when omitted.
     *
     * @since  2.3.0
     */
    final public function __construct(?DatabaseDriver $db = null)
    {
        $this->db = $db ?? Factory::getContainer()->get('DatabaseDriver');
    }

    /**
     * The prefix of the result's rows in #__alfa_meta: lowercase letters and underscores.
     *
     * @since  2.3.0
     */
    abstract public static function key(): string;

    /**
     * The name of the job that computes it, one job for the whole shop: core's, or that of the plugin owner() names.
     *
     * @since  2.3.0
     */
    abstract public static function handler(): string;

    /**
     * Whose job computes it: core's (com_alfa), or the plugin's that keeps the result, as group.element.
     *
     * @since  2.3.0
     */
    public static function owner(): string
    {
        return DueRead::CORE_OWNER;
    }

    /**
     * The sections of finding rows, in the order its page shows them.
     *
     * @return list<string>
     *
     * @since  2.3.0
     */
    abstract public static function sections(): array;

    /**
     * What there is to act on in a stored summary: the kinds of finding with their counts, only those above zero. The
     * dashboard tile and the bell notice say these; an empty answer is nothing to act on.
     *
     * @param array $summary A stored summary.
     *
     * @return array<string, int>
     *
     * @since  2.3.0
     */
    abstract public static function counts(array $summary): array;

    /**
     * The last complete result's summary, or null when none was kept.
     *
     * @return array|null run, now (the moment the run began and judged the data at, UTC), finished_at (UTC), sections
     *                    (section => facts, its count among them), pieces (section => [piece, rows] in order), and what
     *                    the result says beside them.
     *
     * @since  2.3.0
     */
    public function summary(): ?array
    {
        $json = $this->value(name: static::key() . '.result');
        $summary = $json === null ? null : json_decode($json, true);

        return \is_array($summary) && isset($summary['now'], $summary['sections'], $summary['pieces'])
            && \is_array($summary['sections']) && \is_array($summary['pieces']) ? $summary : null;
    }

    /**
     * One page of a section's stored finding rows, read from the pieces the page covers.
     *
     * @param string $section A section.
     * @param int $offset The rows before this page.
     * @param int $limit At most this many rows; 0 for all of them.
     *
     * @return array{rows: list<array>, total: int}
     *
     * @since  2.3.0
     */
    public function rows(string $section, int $offset = 0, int $limit = 0): array
    {
        $summary = $this->summary();
        $pieces = \is_array($summary) ? (array) ($summary['pieces'][$section] ?? []) : [];
        $offset = max(0, $offset);
        $total = 0;
        $wanted = [];

        foreach ($pieces as $entry) {
            $piece = (int) ($entry[0] ?? 0);
            $count = (int) ($entry[1] ?? 0);

            if ($count > 0 && $total + $count > $offset && ($limit <= 0 || $total < $offset + $limit)) {
                $wanted[$piece] = $total;
            }

            $total += $count;
        }

        if ($wanted === []) {
            return ['rows' => [], 'total' => $total];
        }

        $db = $this->db;
        $names = [];

        foreach (array_keys($wanted) as $piece) {
            $names[$piece] = $this->rowsName(section: $section, piece: $piece);
        }

        $values = KeyedColumn::read(
            db: $db,
            query: $db->getQuery(true)
                ->select($db->quoteName(['name', 'value']))
                ->from($db->quoteName('#__alfa_meta'))
                ->whereIn($db->quoteName('name'), array_values($names), ParameterType::STRING),
            key: 'name',
            column: 'value',
        );
        $rows = [];

        foreach ($names as $name) {
            foreach (self::decode(json: isset($values[$name]) ? (string) $values[$name] : null) as $row) {
                $rows[] = $row;
            }
        }

        $first = (int) reset($wanted);

        return ['rows' => \array_slice($rows, $offset - $first, $limit > 0 ? $limit : null), 'total' => $total];
    }

    /**
     * Add a run's rows of a section to what the run gathered, and answer where they are now: the section's pieces, as
     * [piece, rows] each, in order. The last piece is filled to PIECE_ROWS before another is begun; it is read again
     * cut to the rows the run says it holds, so a step done again from the same checkpoint writes its rows once.
     *
     * @param string $section The section.
     * @param list<array> $rows The rows found, in the section's order.
     * @param list<array{0: int, 1: int}> $pieces The section's pieces so far, as the run's checkpoint holds them.
     *
     * @return list<array{0: int, 1: int}>
     *
     * @since  2.3.0
     */
    public function append(string $section, array $rows, array $pieces): array
    {
        $rows = array_values($rows);
        $pieces = array_values($pieces);

        if ($rows === []) {
            return $pieces;
        }

        $last = \count($pieces) - 1;
        $piece = 0;
        $held = [];

        if ($last >= 0) {
            $piece = (int) $pieces[$last][0];
            $count = (int) $pieces[$last][1];

            if ($count < self::PIECE_ROWS) {
                $held = \array_slice(self::decode(json: $this->value(name: $this->nextName(section: $section, piece: $piece))), 0, $count);
            } else {
                $piece++;
                $last = -1;
            }
        }

        while ($rows !== []) {
            $held = [...$held, ...array_splice($rows, 0, self::PIECE_ROWS - \count($held))];
            $this->write(name: $this->nextName(section: $section, piece: $piece), value: self::encode(value: $held));

            if ($last >= 0 && (int) $pieces[$last][0] === $piece) {
                $pieces[$last] = [$piece, \count($held)];
            } else {
                $pieces[] = [$piece, \count($held)];
                $last = \count($pieces) - 1;
            }

            $piece++;
            $held = [];
        }

        return $pieces;
    }

    /**
     * Remove the rows a run gathered and never kept: a run that begins clears what an abandoned one left.
     *
     * @since  2.3.0
     */
    public function clearStaged(): void
    {
        $db = $this->db;
        $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_meta') . ' WHERE ' . $db->quoteName('name') . ' LIKE ' . $this->prefixLike(prefix: static::key() . '.next.'))->execute();
    }

    /**
     * Keep a complete result: the rows its run gathered take the place of the previous result's, and its summary is
     * written, in one transaction.
     *
     * @param array $summary The summary, its pieces those of the gathered rows.
     *
     * @since  2.3.0
     */
    public function publish(array $summary): void
    {
        $db = $this->db;
        $next = static::key() . '.next.';
        $db->transactionStart(true);

        try {
            $db->setQuery('DELETE FROM ' . $db->quoteName('#__alfa_meta') . ' WHERE ' . $db->quoteName('name') . ' LIKE ' . $this->prefixLike(prefix: static::key() . '.rows.'))->execute();
            $db->setQuery(
                'UPDATE ' . $db->quoteName('#__alfa_meta') . ' SET ' . $db->quoteName('name') . ' = CONCAT(' . $db->quote(static::key() . '.rows.') . ', SUBSTRING('
                . $db->quoteName('name') . ', ' . (\strlen($next) + 1) . ')) WHERE ' . $db->quoteName('name') . ' LIKE ' . $this->prefixLike(prefix: $next),
            )->execute();
            $this->write(name: static::key() . '.result', value: self::encode(value: $summary));
            TransactionState::commitLevel(db: $db);
        } catch (Throwable $e) {
            TransactionState::rollBackLevel(db: $db, failure: $e);

            throw $e;
        }
    }

    /**
     * Keep a complete result given whole: its rows by section, laid in pieces, and its summary.
     *
     * @param array $summary The summary (see summary()); its pieces are those of the rows given.
     * @param array<string, list<array>> $rowsBySection The finding rows of each section.
     *
     * @since  2.3.0
     */
    public function store(array $summary, array $rowsBySection): void
    {
        $this->clearStaged();
        $pieces = [];

        foreach (static::sections() as $section) {
            $pieces[$section] = $this->append(section: $section, rows: (array) ($rowsBySection[$section] ?? []), pieces: []);
        }

        $this->publish(summary: ['pieces' => $pieces] + $summary);
    }

    /**
     * What the result was read from changed: it is out of date from now. One write; nothing is computed here.
     *
     * @param DatabaseDriver|null $db The connection; the site's when omitted.
     *
     * @since  2.3.0
     */
    public static function markStale(?DatabaseDriver $db = null): void
    {
        $store = new static(db: $db);
        $store->write(name: static::key() . '.stale', value: gmdate('Y-m-d H:i:s'));
    }

    /**
     * The same mark, once the transaction the change is written in has committed: for a path that may run inside the
     * shop's busy transactions (an order, a payment), so the mark's row is never held locked while they run. With no
     * transaction open it is written at once. A mark that cannot be written is logged, never the caller's failure.
     *
     * @param DatabaseDriver|null $db The connection the change is written on; the site's when omitted.
     *
     * @since  2.3.0
     */
    public static function markStaleAfterCommit(?DatabaseDriver $db = null): void
    {
        $db ??= Factory::getContainer()->get('DatabaseDriver');
        $key = static::key();
        $class = static::class;

        PostCommit::defer(db: $db, label: 'the out of date mark of ' . $key, work: static function () use ($db, $key, $class): void {
            try {
                $class::markStale(db: $db);
            } catch (Throwable $e) {
                Log::add('Stored result ' . $key . ': the out of date mark could not be written: ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
            }
        });
    }

    /**
     * Owe a run of the job: the job, or the one already waiting or running. A second ask joins the one waiting; one
     * made once it has started (running, or between its steps) has it run once more from the start when it ends, since
     * a run judges the data as of its start (the job's policy reruns on merge). A plugin's job is asked for as the
     * plugin, which must be installed and enabled.
     *
     * @param int $minutes Not before this many minutes from now, so a burst of changes is gathered into one run; 0 for
     *                     now.
     *
     * @throws InvalidArgumentException When the plugin that owns the job is not installed and enabled, or does not
     *                                  declare the job.
     *
     * @since  2.3.0
     */
    public static function owe(int $minutes = 0): Enqueued
    {
        $request = self::work()->job(static::handler());

        if ($minutes > 0) {
            $request->notBefore(new DateTimeImmutable('+' . $minutes . ' minutes', new DateTimeZone('UTC')));
        }

        return $request->enqueue();
    }

    /**
     * Check again now, as a result's Check again button: a run due now, or the one already waiting or running joined
     * and made due now (a run joined after it began checks once more from the start when it ends, owe()).
     *
     * @return Enqueued The run, and whether it was joined.
     *
     * @throws InvalidArgumentException When the plugin that owns the job is not installed and enabled, or does not
     *                                  declare the job.
     *
     * @since  2.3.0
     */
    public static function checkNow(): Enqueued
    {
        $queued = static::owe();
        TaskStaff::dueNow(id: $queued->id);

        return $queued;
    }

    /**
     * The background work of the job's owner: core's, or the plugin's as Joomla booted it.
     *
     * @throws InvalidArgumentException When the owner is not an installed and enabled alfa plugin.
     *
     * @since  2.3.0
     */
    private static function work(): BackgroundWork
    {
        $owner = static::owner();

        if ($owner === DueRead::CORE_OWNER) {
            return BackgroundWork::core();
        }

        $plugin = (new JoomlaPluginLayer())->boot(app: Factory::getApplication(), id: PluginId::of($owner));

        if (!$plugin instanceof CMSPlugin) {
            throw new InvalidArgumentException('The stored result ' . static::key() . ' names the owner ' . $owner . ', which Joomla does not boot as a plugin.');
        }

        return BackgroundWork::of($plugin);
    }

    /**
     * The moment of the last change marked, or null when none was.
     *
     * @since  2.3.0
     */
    public function staleSince(): ?string
    {
        return $this->value(name: static::key() . '.stale');
    }

    /**
     * Where the result stands, for its page, its tile and its bell: its state, the last complete summary, the job
     * waiting or running with its progress, the failure of the last run when it failed after the last complete one
     * (said for this request's reader, and as it is stored, which failureWords() keeps for a notice), the moment the
     * result went out of date, and when the schedule runs it next.
     *
     * @return array{state: string, summary: array|null, stale_since: string|null, job: array|null, failure: string, error: string, next_run_at: string|null, scheduled: bool}
     *
     * @since  2.3.0
     */
    public function status(): array
    {
        $summary = $this->summary();
        $db = $this->db;
        $rows = $db->setQuery(
            'SELECT ' . implode(', ', $db->quoteName(['id', 'state', 'created_at', 'finished_at', 'last_error']))
            . ' FROM ' . $db->quoteName(Tasks::TABLE)
            . ' WHERE ' . $db->quoteName('type') . ' = ' . $db->quote(Tasks::TYPE_JOB)
            . ' AND ' . $db->quoteName('owner') . ' = ' . $db->quote(static::owner())
            . ' AND ' . $db->quoteName('handler') . ' = ' . $db->quote(static::handler())
            . ' ORDER BY ' . $db->quoteName('id') . ' DESC',
            0,
            2,
        )->loadAssocList() ?: [];
        $active = null;
        $latest = $rows[0] ?? null;

        foreach ($rows as $row) {
            if (\in_array((string) $row['state'], [Tasks::STATE_PENDING, Tasks::STATE_RUNNING], true)) {
                $active = $row;

                break;
            }
        }

        $failure = '';
        $error = '';

        if ($latest !== null && (string) $latest['state'] === Tasks::STATE_FAILED
            && ($summary === null || (string) ($latest['created_at'] ?? '') > (string) ($summary['finished_at'] ?? ''))) {
            $error = (string) $latest['last_error'];
            $failure = Tasks::errorText($error);
        }

        $since = $summary === null ? null : $this->outOfDateSince(summary: $summary);

        $state = match (true) {
            $active !== null => self::STATE_RUNNING,
            $failure !== '' => self::STATE_FAILED,
            $summary === null => self::STATE_NEVER,
            $since !== null => self::STATE_STALE,
            default => self::STATE_COMPLETE,
        };

        $declaration = WorkDeclarations::find(owner: static::owner(), name: static::handler());
        $every = (int) ($declaration['every_minutes'] ?? 0);
        $scheduled = $declaration !== null && (int) ($declaration['enabled'] ?? 0) === 1 && $every > 0;
        $next = null;

        if ($scheduled) {
            // The schedule owes a run once no run was created within its span: the last run's creation plus the span.
            $next = $latest === null ? gmdate('Y-m-d H:i:s') : gmdate('Y-m-d H:i:s', strtotime(substr((string) $latest['created_at'], 0, 19) . ' UTC') + $every * 60);
        }

        return [
            'state' => $state,
            'summary' => $summary,
            'stale_since' => $since,
            'job' => $active === null ? null : TaskStaff::job(id: (int) $active['id']),
            'failure' => $failure,
            'error' => $failure === '' ? '' : $error,
            'next_run_at' => $next,
            'scheduled' => $scheduled,
        ];
    }

    /**
     * The start of the status's job while it waits for a moment ahead of now, such as a check that gathers a burst of
     * changes into one run: that moment, UTC; null when the job runs, is due, or there is none.
     *
     * @param array $status A status (status()).
     *
     * @since  2.3.0
     */
    public static function startsAt(array $status): ?string
    {
        $job = $status['job'] ?? null;

        if (!\is_array($job) || (string) ($job['state'] ?? '') !== Tasks::STATE_PENDING) {
            return null;
        }

        $at = (string) ($job['run_after'] ?? '');

        return StoredMoment::ahead(utc: $at) ? $at : null;
    }

    /**
     * What there is to act on, judged from a status (status()) and nothing else: the kinds of finding of the stored
     * result with their counts, whether that result is complete, out of date or kept while a new run is on; and the
     * failure of the last run, in its short form. Both are empty when the result was never kept, when a run is on with
     * no earlier result, and when the result found nothing: then the dashboard shows no tile and the bell holds no
     * notice, a tile being for things to act on.
     *
     * @param array $status A status, as status() answers it.
     *
     * @return array{counts: array<string, int>, failure: string}
     *
     * @since  2.3.0
     */
    public static function attention(array $status): array
    {
        $summary = $status['summary'] ?? null;

        return [
            'counts' => \is_array($summary) ? static::counts(summary: $summary) : [],
            'failure' => ($status['state'] ?? '') === self::STATE_FAILED ? TaskDocument::shortError(error: (string) ($status['failure'] ?? '')) : '',
        ];
    }

    /**
     * The failure of a status as the words a notice keeps ({@see Tasks::errorWords()}): said in the language of whoever
     * reads the notice, never in the one the job ran in; '' when the last run did not fail.
     *
     * @param array $status A status, as status() answers it.
     *
     * @since  2.3.0
     */
    public static function failureWords(array $status): NotificationText|string
    {
        return ($status['state'] ?? '') === self::STATE_FAILED && (string) ($status['error'] ?? '') !== '' ? Tasks::errorWords(stored: (string) $status['error']) : '';
    }

    /**
     * The moment the stored result went out of date, or null while it is current: by default the last change marked,
     * when it is at or after the moment the run began. A result whose inputs keep a journal of their own reads it there
     * as well.
     *
     * @param array $summary The stored summary.
     *
     * @since  2.3.0
     */
    protected function outOfDateSince(array $summary): ?string
    {
        $stale = $this->staleSince();

        // At or after the start: a change while the run was on is not in what it kept.
        return $stale !== null && $stale >= (string) $summary['now'] ? $stale : null;
    }

    /**
     * One stored value, or null when the row is missing.
     *
     * @param string $name The fact.
     *
     * @since  2.3.0
     */
    protected function value(string $name): ?string
    {
        $db = $this->db;
        $value = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('value'))
                ->from($db->quoteName('#__alfa_meta'))
                ->where($db->quoteName('name') . ' = ' . $db->quote($name)),
        )->loadResult();

        return $value === null ? null : (string) $value;
    }

    /**
     * Write one fact, new or over the old one, in one statement.
     *
     * @param string $name The fact.
     * @param string $value Its value.
     *
     * @since  2.3.0
     */
    protected function write(string $name, string $value): void
    {
        $db = $this->db;
        $db->setQuery(
            'INSERT INTO ' . $db->quoteName('#__alfa_meta') . ' (' . $db->quoteName('name') . ', ' . $db->quoteName('value') . ')'
            . ' VALUES (' . $db->quote($name) . ', ' . $db->quote($value) . ')'
            . ' ON DUPLICATE KEY UPDATE ' . $db->quoteName('value') . ' = VALUES(' . $db->quoteName('value') . ')',
        )->execute();
    }

    /**
     * The name of a kept piece of a section's rows.
     *
     * @param string $section The section.
     * @param int $piece The piece.
     *
     * @since  2.3.0
     */
    private function rowsName(string $section, int $piece): string
    {
        return static::key() . '.rows.' . $section . '.' . $piece;
    }

    /**
     * The name of a piece a run gathers.
     *
     * @param string $section The section.
     * @param int $piece The piece.
     *
     * @since  2.3.0
     */
    private function nextName(string $section, int $piece): string
    {
        return static::key() . '.next.' . $section . '.' . $piece;
    }

    /**
     * A LIKE pattern, quoted, of every name that begins with a prefix: its underscores and percent signs matched as
     * themselves.
     *
     * @param string $prefix The prefix.
     *
     * @since  2.3.0
     */
    private function prefixLike(string $prefix): string
    {
        return $this->db->quote($this->db->escape($prefix, true) . '%', false);
    }

    /**
     * @param mixed $value A value to keep.
     *
     * @since  2.3.0
     */
    private static function encode(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * A kept list of rows, or none when it is missing or not a list.
     *
     * @param string|null $json The stored value.
     *
     * @return list<array>
     *
     * @since  2.3.0
     */
    private static function decode(?string $json): array
    {
        $rows = $json === null ? null : json_decode($json, true);

        return \is_array($rows) ? array_values($rows) : [];
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Stored;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;

/**
 * The job of a stored result: the run in bounded steps from a checkpoint, each step's finding rows gathered beside the
 * kept result as the step finds them ({@see StoredResult::append()}), never in the checkpoint, which holds only where
 * the run is, its moment and where its rows lie; the last step keeps the result whole and brings what follows it in line
 * (a bell notice). The job's own result is the counts and one sentence.
 *
 * A run begins by clearing what an abandoned run gathered; its moment is the moment it began (or the one its first
 * state names), the moment the result is said to judge the data at. A last step done again after its result was kept
 * (its fence lost) keeps nothing twice: the summary names the run that kept it.
 *
 * The domain's work is the subclass's: where a run begins (begin()), one step (step()), what the summary says beside
 * the counts (describe()) and what follows the result kept (kept()).
 *
 * @since  2.3.0
 */
abstract class StoredResultJob implements JobHandler
{
    /**
     * The store the result is kept in.
     *
     * @param DatabaseDriver $db The connection.
     *
     * @since  2.3.0
     */
    abstract protected function store(DatabaseDriver $db): StoredResult;

    /**
     * Where a run begins: the state its steps need, read once (the moment as `now` when the domain has its own clock,
     * the options, a cursor at the start).
     *
     * @param DatabaseDriver $db The connection.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    abstract protected function begin(DatabaseDriver $db): array;

    /**
     * One step from a state: at most that many units of work.
     *
     * @param DatabaseDriver $db The connection.
     * @param array<string, mixed> $state Where the step goes on from.
     * @param int $units At most this many units.
     *
     * @since  2.3.0
     */
    abstract protected function step(DatabaseDriver $db, array $state, int $units): StoredStep;

    /**
     * What the summary says beside the moment, the sections and the pieces, from the run's last state.
     *
     * @param DatabaseDriver $db The connection.
     * @param array<string, mixed> $state The run's last state.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    protected function describe(DatabaseDriver $db, array $state): array
    {
        return [];
    }

    /**
     * What follows a result kept: a notice brought in line with it.
     *
     * @param StoredResult $store The store.
     * @param array $summary The summary kept.
     *
     * @since  2.3.0
     */
    protected function kept(StoredResult $store, array $summary): void
    {
    }

    /**
     * The findings of a summary in one sentence, for the job's own report; empty for none.
     *
     * @param array $summary The summary.
     *
     * @since  2.3.0
     */
    protected function sentence(array $summary): string
    {
        return '';
    }

    /**
     * The run's state as the checkpoint holds it, or null before its first step: for total(), asked at each claim.
     *
     * @param JobRun $run The job.
     *
     * @return array<string, mixed>|null
     *
     * @since  2.3.0
     */
    protected static function stateOf(JobRun $run): ?array
    {
        $state = $run->checkpoint['state'] ?? null;

        return \is_array($state) && isset($run->checkpoint['run']) ? $state : null;
    }

    /**
     * Load the component's administrator language, in which a stored result's words are said (the job's sentence, a
     * row's values, its notice's figures): a run that a storefront page, the REST API or the console ticks has only its
     * own application's files, and would keep the keys. Said in that application's language, as the shop's e-mails are.
     *
     * @since  2.3.0
     */
    protected static function loadLanguage(): void
    {
        Factory::getApplication()->getLanguage()->load('com_alfa', JPATH_ADMINISTRATOR);
    }

    public function chunk(JobRun $run, int $units): JobChunk
    {
        self::loadLanguage();
        $db = Factory::getContainer()->get('DatabaseDriver');
        $store = $this->store(db: $db);
        $checkpoint = $run->checkpoint;

        if (!\is_array($checkpoint) || !isset($checkpoint['run'], $checkpoint['state']) || !\is_array($checkpoint['state'])) {
            $store->clearStaged();
            $state = $this->begin(db: $db);
            $checkpoint = [
                'run' => bin2hex(random_bytes(8)),
                'now' => (string) ($state['now'] ?? gmdate('Y-m-d H:i:s')),
                'sections' => [],
                'pieces' => [],
                'state' => $state,
            ];
        }

        $step = $this->step(db: $db, state: (array) $checkpoint['state'], units: max(1, $units));

        foreach ($step->rows as $section => $rows) {
            $checkpoint['pieces'][$section] = $store->append(section: (string) $section, rows: (array) $rows, pieces: (array) ($checkpoint['pieces'][$section] ?? []));
        }

        foreach ($step->sections as $section => $facts) {
            $checkpoint['sections'][$section] = (array) $facts + (array) ($checkpoint['sections'][$section] ?? []);
        }

        $checkpoint['state'] = $step->state;

        if (!$step->done) {
            return new JobChunk(units: max(0, $step->units), checkpoint: $checkpoint, finished: false);
        }

        // The last step: every section with its count (the one it was counted with, else its rows), the result kept
        // whole, and what follows it brought in line.
        $sections = [];

        foreach (array_unique([...$store::sections(), ...array_keys((array) $checkpoint['sections'])]) as $section) {
            $kept = array_sum(array_map(static fn (array $piece): int => (int) ($piece[1] ?? 0), (array) ($checkpoint['pieces'][$section] ?? [])));
            $sections[$section] = (array) ($checkpoint['sections'][$section] ?? []) + ['count' => $kept];
        }

        $summary = [
            'run' => (string) $checkpoint['run'],
            'now' => (string) $checkpoint['now'],
            'finished_at' => gmdate('Y-m-d H:i:s'),
            'sections' => $sections,
            'pieces' => (array) $checkpoint['pieces'],
        ] + $this->describe(db: $db, state: $step->state);

        if ((string) ($store->summary()['run'] ?? '') !== $summary['run']) {
            $store->publish(summary: $summary);
        }

        $this->kept(store: $store, summary: $summary);

        return new JobChunk(
            units: max(0, $step->units),
            checkpoint: null,
            finished: true,
            result: (string) json_encode(['counts' => $store::counts(summary: $summary), 'sentence' => $this->sentence(summary: $summary)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }
}

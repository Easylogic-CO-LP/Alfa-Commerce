<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Task\Job;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\BackgroundWork;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\SetupHelper;
use Alfa\Component\Alfa\Administrator\Service\Projection\ProjectionManager;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndex;
use Alfa\Component\Alfa\Administrator\Service\Search\WordIndexProjection;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskError;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Throwable;

/**
 * Write the words of every product the shop's word index owes ({@see WordIndex}): the build of the index, in steps.
 *
 * A pass begins by bringing the index's state to the shop's settings (WordIndex::advance()): the first build, or a new
 * one when the search settings, the content languages, the default language or the way words are made changed. It then
 * walks the products whose words are older than that build, those never written (and those changed since) first, in
 * the order of the key on #__alfa_items.search_build, and writes each in every content language under the product's
 * lock, as a save writes it (ProjectionManager with the index's projection alone): a save meeting the job on a product
 * waits for it, so the newer words always win. A product another writer holds past the step's deadline is walked again
 * from it at the next step. A product whose words fail is logged and keeps its build, so it is owed still and the next
 * run writes it; the pass goes on. The end of the first pass records the index as built.
 *
 * Runs by itself once an hour (a pass that finds nothing owed is two counts), when asked by the installation, by a
 * change of the search settings or the content languages, and from Tools. Heavy: it holds the products' locks, as the
 * catalogue job does, and never runs beside it. It keeps its own transactions, as the catalogue job does: each product
 * is written in a transaction begun after its lock's grant.
 *
 * @since  2.3.0
 */
final class WordIndexJob implements JobHandler
{
    /**
     * The handler's name, and its one scope.
     *
     * @since  2.3.0
     */
    public const NAME = 'search.words';

    /**
     * The products a pass names as failed in its report.
     *
     * @since  2.3.0
     */
    private const REPORT_IDS = 20;

    /**
     * Owe a pass: the job, or the one already waiting or running.
     *
     * @return int The job.
     *
     * @since  2.3.0
     */
    public static function enqueue(): int
    {
        return BackgroundWork::core()->job(self::NAME)->enqueue()->id;
    }

    public function policy(): JobPolicy
    {
        // Below the catalogue job (30): the rebuilds a save left owed are the shop's correctness and come first, and
        // they write the products' words too. Above the thumbnails (20) and an engine's rebuild (10).
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_SEARCH_WORDS', weight: JobPolicy::HEAVY, priority: 25, initialUnits: 20, rerunOnMerge: true, ownTransactions: true, everyMinutes: 60);
    }

    public function total(JobRun $run): int
    {
        $state = WordIndex::advance();

        return (int) $this->db()->setQuery(
            'SELECT COUNT(*) FROM ' . $this->db()->quoteName('#__alfa_items') . ' WHERE ' . $this->db()->quoteName('search_build') . ' < ' . $state['build'],
        )->loadResult();
    }

    public function chunk(JobRun $run, int $units): JobChunk
    {
        WordIndex::forget();
        $build = WordIndex::state()['build'];

        if ($build < 1) {
            throw new TaskError('COM_ALFA_TASKS_ERROR_SEARCH_WORDS_STATE');
        }

        $at = (array) ($run->checkpoint['at'] ?? [-1, 0]);
        [$atBuild, $atId] = [(int) ($at[0] ?? -1), (int) ($at[1] ?? 0)];
        $failed = array_map('intval', (array) ($run->checkpoint['failed'] ?? []));
        $failures = (int) ($run->checkpoint['failures'] ?? 0);
        $db = $this->db();
        $column = $db->quoteName('search_build');
        $owed = $db->setQuery(
            'SELECT ' . $db->quoteName('id') . ', ' . $column . ' FROM ' . $db->quoteName('#__alfa_items')
            . ' WHERE ' . $column . ' < ' . $build
            . ' AND (' . $column . ' > ' . $atBuild . ' OR (' . $column . ' = ' . $atBuild . ' AND ' . $db->quoteName('id') . ' > ' . $atId . '))'
            . ' ORDER BY ' . $column . ', ' . $db->quoteName('id'),
            0,
            max(1, $units),
        )->loadRowList() ?: [];

        if ($owed === []) {
            return $this->finish(walked: $run->doneUnits, failures: $failures, failed: $failed);
        }

        // Each product in its own transaction, under its lock asked with the step's deadline; one that fails is rolled
        // back alone and keeps its build.
        $answer = (new ProjectionManager(projections: [new WordIndexProjection()]))->syncItemsOrFail(
            itemIds: array_map(static fn (array $row): int => (int) $row[0], $owed),
            until:   $run->until,
        );
        $positions = [];

        foreach ($owed as [$itemId, $itemBuild]) {
            $positions[(int) $itemId] = [(int) $itemBuild, (int) $itemId];
        }

        $failures += \count($answer['failed']);
        $failed = \array_slice(array_values(array_unique(array_merge($failed, $answer['failed']))), 0, self::REPORT_IDS);

        if ($answer['failed'] !== []) {
            Log::add('[WordIndexJob] The search words of products ' . implode(', ', $answer['failed']) . ' were not written; they stay owed.', Log::WARNING, 'com_alfa.search');
        }

        // A product another writer held: the walk goes on from it at the next step, the products before it done.
        if ($answer['busy'] !== []) {
            $first = min(array_map(static fn (int $itemId): array => $positions[$itemId], array_map('intval', $answer['busy'])));
            $done = \count(array_filter($positions, static fn (array $position): bool => $position < $first));

            return new JobChunk(
                units:      $done,
                checkpoint: ['at' => [$first[0], $first[1] - 1], 'failures' => $failures, 'failed' => $failed],
                finished:   false,
            );
        }

        $last = end($positions);

        return new JobChunk(
            units:      \count($owed),
            checkpoint: ['at' => $last, 'failures' => $failures, 'failed' => $failed],
            finished:   false,
        );
    }

    /**
     * The pass is over: recorded (the index is built from its first pass on), and its report. A product whose words
     * failed stays owed: a search reads it directly meanwhile, the Tools card counts it, and the next run writes it.
     *
     * @param int $walked The products the pass walked.
     * @param int $failures The products whose words failed.
     * @param int[] $failed The first of them.
     *
     * @since  2.3.0
     */
    private function finish(int $walked, int $failures, array $failed): JobChunk
    {
        $first = WordIndex::state()['built_at'] === null;
        WordIndex::passed();

        // The setup checklist's row reads where the index stands: told when the first build ended or a pass wrote words.
        if ($first || $walked > 0) {
            try {
                SetupHelper::invalidate();
            } catch (Throwable $e) {
                Log::add('[WordIndexJob] The setup checklist was not told the search index changed: ' . ErrorText::of($e), Log::WARNING, 'com_alfa.search');
            }
        }

        return new JobChunk(
            units:    0,
            checkpoint: null,
            finished: true,
            result:   (string) json_encode(['walked' => $walked, 'failures' => $failures, 'failed' => $failed]),
        );
    }

    /**
     * The site's connection.
     *
     * @since  2.3.0
     */
    private function db(): \Joomla\Database\DatabaseInterface
    {
        return Factory::getContainer()->get('DatabaseDriver');
    }
}

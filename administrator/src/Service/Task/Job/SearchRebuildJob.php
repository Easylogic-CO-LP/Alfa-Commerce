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
use Alfa\Component\Alfa\Administrator\Service\Search\CatalogDocumentSource;
use Alfa\Component\Alfa\Administrator\Service\Search\RebuildableEngine;
use Alfa\Component\Alfa\Administrator\Service\Search\RebuildProgress;
use Alfa\Component\Alfa\Administrator\Service\Search\RebuildRunner;
use Alfa\Component\Alfa\Administrator\Service\Search\RebuildStore;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchEngineInterface;
use Alfa\Component\Alfa\Administrator\Service\Search\SearchEngineRegistry;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskError;
use Joomla\CMS\Language\Text;
use Throwable;

/**
 * Rebuild the search index of the configured engine, through core's RebuildRunner and its RebuildStore row.
 *
 * The first chunk opens a new generation of the index; every chunk walks the catalogue from the store's cursor and
 * writes into that generation, which nobody reads until it is activated. The finish then takes three steps of its own:
 * one rewrites what was saved while the walk ran; then the engine is waited for until it has applied what it
 * acknowledged, each step waiting at most what its tick has left (a tick of one second waits a second, never the whole
 * window), the window of FINISH_TIMEOUT counted across the steps from the first; last the generation is activated once
 * and the store closed. The engine's writes go to the inactive generation, so a chunk the fence rolls back left nothing a
 * reader sees. Heavy. A second full rebuild request while it runs asks one more run, from the start.
 *
 * @since  2.2.0
 */
final class SearchRebuildJob implements JobHandler
{
    /**
     * The handler's name.
     *
     * @since  2.2.0
     */
    public const NAME = 'search.rebuild';

    /**
     * How long an asynchronous engine is waited for to apply what it acknowledged, in seconds: a window counted across
     * the finish's steps from the first, each step waiting at most what its tick has left. A window that ends unsettled
     * fails the step (tried again with the runner's backoff, in a window of its own).
     *
     * @since  2.2.0
     */
    public const FINISH_TIMEOUT = 20.0;

    /**
     * The scope of an engine's rebuild.
     *
     * @param string $engine The engine's key.
     *
     * @since  2.2.0
     */
    public static function scopeFor(string $engine): string
    {
        return self::NAME . ':' . $engine;
    }

    /**
     * Owe a full rebuild of an engine's index: the job, or the one already waiting or running.
     *
     * @param string $engine The engine's key.
     *
     * @return int The job.
     *
     * @since  2.2.0
     */
    public static function enqueueFor(string $engine): int
    {
        return BackgroundWork::core()->job(self::NAME)->scope($engine)->with(['engine' => $engine])->enqueue()->id;
    }

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_SEARCH_REBUILD', weight: JobPolicy::HEAVY, priority: 10, initialUnits: 50, rerunOnMerge: true);
    }

    public function total(JobRun $run): int
    {
        $key = (string) ($run->payload['engine'] ?? '');
        $store = new RebuildStore();
        $progress = $store->current($key);

        // The open, a committed step of its own at the claim, before any chunk: the engine's new generation (an effect
        // outside the database), then its store row at once, outside any chunk transaction, so a failed chunk resumes
        // the same generation and the live saves of the walk are noted. A row that cannot be written drops the
        // generation it would have named.
        if ($progress === null) {
            $runner = new RebuildRunner(new CatalogDocumentSource(), $this->engine(key: $key)->indexer());
            $progress = $runner->start();

            try {
                $store->open($key, $progress);
            } catch (Throwable $e) {
                $runner->discard($progress);

                throw $e;
            }
        }

        return $progress->total;
    }

    public function chunk(JobRun $run, int $units): JobChunk
    {
        $key = (string) ($run->payload['engine'] ?? '');
        $store = new RebuildStore();
        $runner = new RebuildRunner(new CatalogDocumentSource(), $this->engine(key: $key)->indexer());
        $progress = $store->current($key);

        if ($progress === null) {
            throw new TaskError('COM_ALFA_TASKS_ERROR_SEARCH_NOT_OPEN', [self::engineName(key: $key)]);
        }

        // The walk is over: the finish, in steps of its own.
        if ($progress->enumerated) {
            return $this->finish(run: $run, store: $store, runner: $runner, key: $key, progress: $progress);
        }

        $before = $progress->processed;

        do {
            $progress = $runner->step($progress);
        } while (!$progress->enumerated && $progress->processed - $before < $units);

        $store->save($key, $progress);

        return new JobChunk(
            units: $progress->processed - $before,
            checkpoint: $progress->enumerated ? ['finish' => true] : ['cursor' => $progress->cursor],
            finished: false,
        );
    }

    /**
     * One step of the finish, by the stage the checkpoint names: reconcile (what was saved while the walk ran written
     * again), settle (the engine waited for, at most what the tick has left, within the window counted from the
     * stage's first step), activate (the generation activated once, the store closed).
     *
     * The activation is recorded first, by compare-and-set on the store row that this chunk's transaction holds until
     * its fence: another tick of the job finds it recorded and does not activate the generation again. A settle step
     * that begins after its window ended (the step before failed, and this is its retry) begins a window of its own.
     *
     * @param JobRun $run The job.
     * @param RebuildStore $store The rebuilds' store.
     * @param RebuildRunner $runner The runner over the engine's indexer.
     * @param string $key The engine's key.
     * @param RebuildProgress $progress The walk, enumerated.
     *
     * @throws TaskError When the engine has not settled when the window ends.
     *
     * @since  2.3.0
     */
    private function finish(JobRun $run, RebuildStore $store, RebuildRunner $runner, string $key, RebuildProgress $progress): JobChunk
    {
        $finish = \is_array($run->checkpoint) ? $run->checkpoint : [];
        $stage = \is_string($finish['finish'] ?? null) ? (string) $finish['finish'] : 'reconcile';

        if ($stage === 'reconcile') {
            $reconciled = $runner->reconcile(progress: $progress, records: $store->writtenDuringRebuild($key));

            return new JobChunk(units: 0, checkpoint: ['finish' => 'settle', 'reconciled' => $reconciled, 'since' => microtime(true)], finished: false);
        }

        if ($stage === 'settle') {
            $now = microtime(true);
            $since = (float) ($finish['since'] ?? $now);

            if ($now >= $since + self::FINISH_TIMEOUT) {
                $since = $now;
            }

            $deadline = $since + self::FINISH_TIMEOUT;
            $left = $run->until === null ? self::FINISH_TIMEOUT : $run->until - $now;

            if (!$runner->settle(progress: $progress, timeoutSeconds: max(0.1, min($deadline - $now, $left)))) {
                if (microtime(true) >= $deadline) {
                    throw new TaskError('COM_ALFA_TASKS_ERROR_SEARCH_NOT_SETTLED', [self::engineName(key: $key), (int) self::FINISH_TIMEOUT]);
                }

                return new JobChunk(units: 0, checkpoint: ['since' => $since] + $finish, finished: false);
            }

            return new JobChunk(units: 0, checkpoint: ['finish' => 'activate'] + $finish, finished: false);
        }

        if ($store->markActivated($key, $progress->generation)) {
            $runner->activate(progress: $progress, reconciled: (int) ($finish['reconciled'] ?? 0));
        }

        $store->close($key);

        return new JobChunk(units: 0, checkpoint: null, finished: true);
    }

    /**
     * The configured rebuildable engine the job is for.
     *
     * @param string $key The engine's key the job names.
     *
     * @throws TaskError When it is no longer the configured rebuildable engine.
     *
     * @since  2.2.0
     */
    private function engine(string $key): SearchEngineInterface&RebuildableEngine
    {
        $engine = (new SearchEngineRegistry())->configured();

        if (!$engine instanceof RebuildableEngine || $engine->key() !== $key) {
            throw new TaskError('COM_ALFA_TASKS_ERROR_SEARCH_ENGINE_CHANGED', [self::engineName(key: $key)]);
        }

        return $engine;
    }

    /**
     * An engine's name as the engine picker shows it, for a failure staff read; the key when no engine of it is
     * registered any more.
     *
     * @param string $key The engine's key.
     *
     * @since  2.2.0
     */
    public static function engineName(string $key): string
    {
        $engine = SearchEngineRegistry::shared()->all()[$key] ?? null;

        return $engine === null ? $key : Text::_($engine->label());
    }
}

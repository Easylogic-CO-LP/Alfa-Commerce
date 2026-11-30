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
use Alfa\Component\Alfa\Administrator\Background\Enqueued;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataset;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskFailure;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskSettleListener;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskSettlement;
use DateTimeImmutable;
use DateTimeZone;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * The names of the countries and regions in one content language, written into the shop's places: from the language's
 * file on cdn.alfacommerce.gr, English where the list has no file or no name in that language. One job a language, its
 * scope the language's table suffix (de_de); asked for every content language other than English on installation and on an update that
 * brings another version of the list, when the shop adds a content language, and after staff load a country's
 * regions. Nobody presses anything for it.
 *
 * The first step downloads the file, when one is needed, and keeps in the checkpoint only the names of the places the
 * shop has; the next steps write them, a batch of places at a time ({@see PlaceImport::applyLanguage()}), never over a
 * name the shop changed. A download that fails changes nothing and stays owed: the failure is kept for the screen
 * ({@see PlaceImport::META_NAMES}), the language keeps the names it has, and the runner tries again by itself, an hour
 * later the first time and a day later after that, and once a day after it gives up, until the names come. That
 * finishes one download; nothing is checked on a schedule. Light; its steps call cdn.alfacommerce.gr.
 *
 * @since  2.3.0
 */
final class PlaceNamesJob implements JobHandler, TaskSettleListener
{
    /**
     * The handler's name.
     *
     * @since  2.3.0
     */
    public const NAME = 'places.names';

    /**
     * Places one step writes first; the runner sizes the next steps by the time it took.
     *
     * @since  2.3.0
     */
    private const FIRST_BATCH = 200;

    /**
     * Seconds the first failed download waits at least before it is tried again, and every later one.
     *
     * @since  2.3.0
     */
    private const RETRY_AFTER = [3600, 86400];

    /**
     * The scope key of a language's job: the job's name and the language's table suffix, lower case as a job's scope is
     * written (places.names:de_de for de-DE).
     *
     * @param string $suffix The language's table suffix or tag (de_de, de-DE).
     *
     * @since  2.3.0
     */
    public static function scopeFor(string $suffix): string
    {
        return self::NAME . ':' . MultilingualHelper::normaliseTag(tag: $suffix);
    }

    /**
     * What a language's job covers, as the Background screen says it: the names in that language, the language named
     * as Joomla shows it.
     *
     * @param string $scopeKey The job's scope key ({@see self::scopeFor()}).
     *
     * @since  2.3.0
     */
    public static function covers(string $scopeKey): string
    {
        return Text::sprintf('COM_ALFA_TASKS_COVERS_PLACES_NAMES', MultilingualHelper::languageTitle(langCode: substr($scopeKey, \strlen(self::NAME) + 1)));
    }

    /**
     * Owe a language its names: its job, or the one it already has. Its scope and its payload are the language's table
     * suffix (de_de), lower case.
     *
     * @param string $suffix The language's table suffix or tag (de_de, de-DE).
     * @param DateTimeImmutable|null $notBefore Not before this moment; at once when absent.
     *
     * @since  2.3.0
     */
    public static function enqueueFor(string $suffix, ?DateTimeImmutable $notBefore = null): Enqueued
    {
        $suffix = MultilingualHelper::normaliseTag(tag: $suffix);
        $request = BackgroundWork::core()->job(self::NAME)->scope($suffix)->with(['language' => $suffix]);

        if ($notBefore !== null) {
            $request->notBefore($notBefore);
        }

        return $request->enqueue();
    }

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_PLACES_NAMES', weight: JobPolicy::LIGHT, priority: 5, initialUnits: self::FIRST_BATCH, rerunOnMerge: true, ownTransactions: true, callsOut: true);
    }

    public function total(JobRun $run): int
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        return 1 + (int) $db->setQuery(
            'SELECT COUNT(*) FROM ' . $db->quoteName(PlaceImport::TABLE) . ' WHERE ' . $db->quoteName('source_key') . ' IS NOT NULL',
        )->loadResult();
    }

    public function chunk(JobRun $run, int $units): JobChunk
    {
        $suffix = MultilingualHelper::normaliseTag(tag: (string) ($run->payload['language'] ?? ''));
        $db = Factory::getContainer()->get('DatabaseDriver');
        $dataset = new PlaceDataset();
        $import = new PlaceImport(db: $db, dataset: $dataset);
        $tag = array_search($suffix, MultilingualHelper::publishedLanguages(), true);

        // A language no longer a content language has no places to name.
        if ($tag === false) {
            return new JobChunk(units: 1, checkpoint: null, finished: true, result: json_encode(['language' => $suffix, 'gone' => true]));
        }

        $state = $run->checkpoint;

        if (!\is_array($state) || !isset($state['after'])) {
            $source = $dataset->languageSource(tag: (string) $tag);
            $names = [];

            if ($source['kind'] === 'cdn') {
                try {
                    $names = $this->ownNames(db: $db, names: $dataset->languageNames(id: $source['id']));
                } catch (PlaceDataUnavailable $e) {
                    $attempts = (int) ($import->languagesApplied()[$suffix]['attempts'] ?? 0) + 1;
                    $import->recordLanguage(suffix: $suffix, entry: ['version' => $dataset->version(), 'source' => $source['id'], 'failed' => $e->kind, 'detail' => $e->getMessage(), 'attempts' => (string) $attempts]);

                    throw TaskFailure::retry(
                        message: \sprintf('The names in %s were not downloaded: %s', (string) $tag, $e->getMessage()),
                        previous: $e,
                        after: self::RETRY_AFTER[$attempts === 1 ? 0 : 1],
                    );
                }
            }

            return new JobChunk(units: 1, checkpoint: ['source' => $source, 'names' => $names, 'after' => 0, 'written' => 0], finished: false);
        }

        $step = $import->applyLanguage(suffix: $suffix, source: (array) $state['source'], names: (array) $state['names'], after: (int) $state['after'], limit: max(1, $units));
        $written = (int) $state['written'] + $step['written'];

        if ($step['more']) {
            return new JobChunk(units: max(1, $units), checkpoint: ['after' => $step['last'], 'written' => $written] + $state, finished: false);
        }

        $source = (array) $state['source'];
        $import->recordLanguage(suffix: $suffix, entry: ['version' => $dataset->version(), 'source' => (string) ($source['kind'] === 'cdn' ? $source['id'] : 'en')]);

        return new JobChunk(units: max(1, $units), checkpoint: null, finished: true, result: json_encode(['language' => $suffix, 'written' => $written], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * The downloaded names of the places the shop has, by key: what the checkpoint keeps.
     *
     * @param DatabaseInterface $db The connection.
     * @param array<string, string> $names Every name of the file.
     *
     * @return array<string, string>
     *
     * @since  2.3.0
     */
    private function ownNames(DatabaseInterface $db, array $names): array
    {
        $keys = $db->setQuery(
            'SELECT ' . $db->quoteName('source_key') . ' FROM ' . $db->quoteName(PlaceImport::TABLE) . ' WHERE ' . $db->quoteName('source_key') . ' IS NOT NULL',
        )->loadColumn() ?: [];

        return array_intersect_key($names, array_flip(array_map('strval', $keys)));
    }

    /**
     * A language's job the runner gave up on is asked again a day later, until its names come.
     *
     * @param TaskSettlement $settlement How the job ended.
     *
     * @since  2.3.0
     */
    public function settled(TaskSettlement $settlement): void
    {
        $suffix = MultilingualHelper::normaliseTag(tag: (string) ($settlement->payload['language'] ?? ''));

        if ($settlement->event === TaskSettlement::RUN && $settlement->state === Tasks::STATE_FAILED && $suffix !== '') {
            self::enqueueFor(suffix: $suffix, notBefore: new DateTimeImmutable('+1 day', new DateTimeZone('UTC')));
        }
    }
}

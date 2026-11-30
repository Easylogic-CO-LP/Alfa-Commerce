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
use Alfa\Component\Alfa\Administrator\Service\Log\AlfaLog;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataset;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceDataUnavailable;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseInterface;

/**
 * The names of the countries and regions in one content language, written into the shop's places: from the package
 * for English and Greek, from the language's file on cdn.alfacommerce.gr for any other, English where the list has
 * none in that language. One job a language, its scope the language; asked when the shop has a content language the
 * package names no place in (installation, update, a content language added), after staff load a country's regions,
 * and by Download names on the Countries/Regions screen.
 *
 * The first step downloads the file, when one is needed, and keeps in the checkpoint only the names of the places the
 * shop has; the next steps write them, a batch of places at a time ({@see PlaceImport::applyLanguage()}), never over a
 * name the shop changed. A download that fails changes nothing: the job ends, the failure is kept for the screen
 * ({@see PlaceImport::META_NAMES}) and the log, and the language keeps its English names until the next ask. Light;
 * its steps call cdn.alfacommerce.gr.
 *
 * @since  2.3.0
 */
final class PlaceNamesJob implements JobHandler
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
     * The scope of a language's job.
     *
     * @param string $suffix The language's table suffix (de_de).
     *
     * @since  2.3.0
     */
    public static function scopeFor(string $suffix): string
    {
        return self::NAME . ':' . $suffix;
    }

    /**
     * Owe a language its names: its job, or the one it already has.
     *
     * @param string $suffix The language's table suffix.
     *
     * @since  2.3.0
     */
    public static function enqueueFor(string $suffix): Enqueued
    {
        return BackgroundWork::core()->job(self::NAME)->scope($suffix)->with(['language' => $suffix])->enqueue();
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
                    $import->recordLanguage(suffix: $suffix, entry: ['version' => $dataset->version(), 'source' => $source['id'], 'failed' => $e->kind, 'detail' => $e->getMessage()]);
                    AlfaLog::register();
                    Log::add(\sprintf('The names in %s were not downloaded: %s', (string) $tag, $e->getMessage()), Log::WARNING, 'com_alfa.places');

                    return new JobChunk(units: 1, checkpoint: null, finished: true, result: json_encode(['language' => $suffix, 'failed' => $e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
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
        $import->recordLanguage(suffix: $suffix, entry: ['version' => $dataset->version(), 'source' => (string) ($source['kind'] === 'none' ? 'en' : $source['id'])]);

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
}

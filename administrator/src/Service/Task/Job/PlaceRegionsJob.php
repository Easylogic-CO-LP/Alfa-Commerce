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
use Joomla\Database\DatabaseDriver;

/**
 * A new version of the countries and regions list reaching the regions a shop loaded: one job a country, its scope
 * the country's key, asked by the update that brings the version ({@see PlaceImport::oweRegions()}). Its one step
 * downloads the country's file and loads its regions again as a renewal ({@see PlaceImport::loadRegions()}): the
 * regions the version brought are added unpublished, the shop's own names and codes stay, nothing is deleted.
 *
 * A download that fails changes nothing and is tried again by the runner, an hour later at first, then on the tasks'
 * longer waits, and once a day after the runner gives up, until it succeeds. Light; its step calls cdn.alfacommerce.gr.
 *
 * @since  2.3.0
 */
final class PlaceRegionsJob implements JobHandler, TaskSettleListener
{
    /**
     * The handler's name.
     *
     * @since  2.3.0
     */
    public const NAME = 'places.regions';

    /**
     * Seconds a failed download waits at least before it is tried again.
     *
     * @since  2.3.0
     */
    public const RETRY_AFTER = 3600;

    /**
     * The scope of a country's job.
     *
     * @param string $country The country's key.
     *
     * @since  2.3.0
     */
    public static function scopeFor(string $country): string
    {
        return self::NAME . ':' . $country;
    }

    /**
     * Owe a country its regions of this version: its job, or the one it already has.
     *
     * @param string $country The country's key.
     * @param DateTimeImmutable|null $notBefore Not before this moment; at once when absent.
     *
     * @since  2.3.0
     */
    public static function enqueueFor(string $country, ?DateTimeImmutable $notBefore = null): Enqueued
    {
        $request = BackgroundWork::core()->job(self::NAME)->scope($country)->with(['country' => $country]);

        if ($notBefore !== null) {
            $request->notBefore($notBefore);
        }

        return $request->enqueue();
    }

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_PLACES_REGIONS', weight: JobPolicy::LIGHT, priority: 5, initialUnits: 1, ownTransactions: true, callsOut: true);
    }

    public function total(JobRun $run): int
    {
        return 1;
    }

    public function chunk(JobRun $run, int $units): JobChunk
    {
        $key = (string) ($run->payload['country'] ?? '');
        /** @var DatabaseDriver $db */
        $db = Factory::getContainer()->get('DatabaseDriver');
        $import = new PlaceImport(db: $db, dataset: new PlaceDataset());

        // Loaded from this version already, or no longer a country staff loaded: nothing to bring.
        if (!\in_array($key, $import->regionsOwed(), true)) {
            return new JobChunk(units: 1, checkpoint: null, finished: true, result: json_encode(['country' => $key, 'owed' => false]));
        }

        $countryId = (int) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName(PlaceImport::TABLE))
                ->where($db->quoteName('source_key') . ' = :key')
                ->where($db->quoteName('parent_id') . ' = 0')
                ->bind(':key', $key),
        )->loadResult();

        if ($countryId <= 0) {
            $import->forgetLoaded(country: $key);

            return new JobChunk(units: 1, checkpoint: null, finished: true, result: json_encode(['country' => $key, 'gone' => true]));
        }

        try {
            $report = $import->loadRegions(countryId: $countryId, renewal: true);
        } catch (PlaceDataUnavailable $e) {
            throw TaskFailure::retry(message: \sprintf('The regions of %s were not downloaded: %s', $key, $e->getMessage()), previous: $e, after: self::RETRY_AFTER);
        }

        return new JobChunk(units: 1, checkpoint: null, finished: true, result: json_encode(
            ['country' => $key, 'added' => $report['added'], 'named' => $report['named'], 'kept' => $report['kept'], 'retired' => $report['retired']],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        ));
    }

    /**
     * A country's job the runner gave up on is asked again a day later, until its regions arrive.
     *
     * @param TaskSettlement $settlement How the job ended.
     *
     * @since  2.3.0
     */
    public function settled(TaskSettlement $settlement): void
    {
        $key = (string) ($settlement->payload['country'] ?? '');

        if ($settlement->event === TaskSettlement::RUN && $settlement->state === Tasks::STATE_FAILED && $key !== '') {
            self::enqueueFor(country: $key, notBefore: new DateTimeImmutable('+1 day', new DateTimeZone('UTC')));
        }
    }
}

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
use Alfa\Component\Alfa\Site\Service\Place\PlaceTree;
use DateTimeImmutable;
use DateTimeZone;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;

/**
 * A new version of the countries and regions list reaching the regions a shop loaded: one job a country, its scope
 * the country's key in lower case, asked by the update that brings the version ({@see PlaceImport::oweRegions()}). Its one step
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
     * The scope key of a country's job: the job's name and the country's key in lower case, as a job's scope is written
     * (places.regions:gr for GR).
     *
     * @param string $country The country's key, in either case.
     *
     * @since  2.3.0
     */
    public static function scopeFor(string $country): string
    {
        return self::NAME . ':' . self::scope(country: $country);
    }

    /**
     * What a country's job covers, as the Background screen says it: the regions of that country, by its name in the
     * language of the page.
     *
     * @param string $scopeKey The job's scope key ({@see self::scopeFor()}).
     *
     * @since  2.3.0
     */
    public static function covers(string $scopeKey): string
    {
        $key = self::key(country: substr($scopeKey, \strlen(self::NAME) + 1));
        $db = Factory::getContainer()->get('DatabaseDriver');
        $id = (int) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName(PlaceImport::TABLE))
                ->where($db->quoteName('source_key') . ' = :key')
                ->where($db->quoteName('parent_id') . ' = 0')
                ->bind(':key', $key),
        )->loadResult();

        return Text::sprintf('COM_ALFA_TASKS_COVERS_PLACES_REGIONS', ($id > 0 ? PlaceTree::name(placeId: $id) : null) ?? $key);
    }

    /**
     * Owe a country its regions of this version: its job, or the one it already has. The job's scope is the key in lower
     * case; its payload keeps the key as the list writes it.
     *
     * @param string $country The country's key, in either case.
     * @param DateTimeImmutable|null $notBefore Not before this moment; at once when absent.
     *
     * @since  2.3.0
     */
    public static function enqueueFor(string $country, ?DateTimeImmutable $notBefore = null): Enqueued
    {
        $key = self::key(country: $country);
        $request = BackgroundWork::core()->job(self::NAME)->scope(self::scope(country: $key))->with(['country' => $key]);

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
        $key = self::key(country: (string) ($run->payload['country'] ?? ''));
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
        $key = self::key(country: (string) ($settlement->payload['country'] ?? ''));

        if ($settlement->event === TaskSettlement::RUN && $settlement->state === Tasks::STATE_FAILED && $key !== '') {
            self::enqueueFor(country: $key, notBefore: new DateTimeImmutable('+1 day', new DateTimeZone('UTC')));
        }
    }

    /**
     * A country's key as the list writes it: two capital letters (GR).
     *
     * @param string $country The key, in either case.
     *
     * @since  2.3.0
     */
    private static function key(string $country): string
    {
        return strtoupper(trim($country));
    }

    /**
     * A country's key as a job's scope: lower case, the only case a scope takes (gr).
     *
     * @param string $country The key, in either case.
     *
     * @since  2.3.0
     */
    private static function scope(string $country): string
    {
        return strtolower(trim($country));
    }
}

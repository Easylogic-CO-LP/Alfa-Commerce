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
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceImport;
use Alfa\Component\Alfa\Administrator\Service\Place\PlaceOrder;
use Alfa\Component\Alfa\Administrator\Service\Task\JobChunk;
use Alfa\Component\Alfa\Administrator\Service\Task\JobHandler;
use Alfa\Component\Alfa\Administrator\Service\Task\JobPolicy;
use Alfa\Component\Alfa\Administrator\Service\Task\JobRun;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseDriver;

/**
 * The order of the countries and regions in one content language, made for every place ({@see PlaceOrder}): one job a
 * language, its scope the language's table suffix (de_de); asked when a content language's order was never made (a new
 * shop, the update that brings it, a content language added). Each step makes the rows of a batch of places in the
 * order of their ids, each from its chain as it is now; the last marks the language built, and the Countries/Regions
 * list then pages through that order. Light; it calls no other system.
 *
 * @since  2.3.0
 */
final class PlaceOrderJob implements JobHandler
{
    /**
     * The handler's name.
     *
     * @since  2.3.0
     */
    public const NAME = 'places.order';

    /**
     * Places one step orders first; the runner sizes the next steps by the time it took.
     *
     * @since  2.3.0
     */
    private const FIRST_BATCH = 500;

    /**
     * The scope key of a language's job: the job's name and the language's table suffix (places.order:de_de).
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
     * Owe a language its order: its job, or the one it already has.
     *
     * @param string $suffix The language's table suffix or tag (de_de, de-DE).
     *
     * @since  2.3.0
     */
    public static function enqueueFor(string $suffix): Enqueued
    {
        $suffix = MultilingualHelper::normaliseTag(tag: $suffix);

        return BackgroundWork::core()->job(self::NAME)->scope($suffix)->with(['language' => $suffix])->enqueue();
    }

    /**
     * What a language's job covers, as the Background screen says it: the order in that language, the language named
     * as Joomla shows it.
     *
     * @param string $scopeKey The job's scope key ({@see self::scopeFor()}).
     *
     * @since  2.3.0
     */
    public static function covers(string $scopeKey): string
    {
        return Text::sprintf('COM_ALFA_TASKS_COVERS_PLACES_ORDER', MultilingualHelper::languageTitle(langCode: substr($scopeKey, \strlen(self::NAME) + 1)));
    }

    public function policy(): JobPolicy
    {
        return new JobPolicy(label: 'COM_ALFA_TASKS_HANDLER_PLACES_ORDER', weight: JobPolicy::LIGHT, priority: 5, initialUnits: self::FIRST_BATCH, rerunOnMerge: true);
    }

    public function total(JobRun $run): int
    {
        $db = Factory::getContainer()->get('DatabaseDriver');

        return 1 + (int) $db->setQuery('SELECT COUNT(*) FROM ' . $db->quoteName(PlaceImport::TABLE))->loadResult();
    }

    public function chunk(JobRun $run, int $units): JobChunk
    {
        $suffix = MultilingualHelper::normaliseTag(tag: (string) ($run->payload['language'] ?? ''));
        /** @var DatabaseDriver $db */
        $db = Factory::getContainer()->get('DatabaseDriver');
        $order = new PlaceOrder(db: $db);

        // A language no longer a content language has no order to make.
        if (!\in_array($suffix, MultilingualHelper::publishedLanguages(), true)) {
            return new JobChunk(units: 1, checkpoint: null, finished: true, result: json_encode(['language' => $suffix, 'gone' => true]));
        }

        $after = (int) ($run->checkpoint['after'] ?? 0);
        $step = $order->rebuild(suffix: $suffix, after: $after, limit: max(1, $units));

        if ($step['more']) {
            return new JobChunk(units: max(1, $units), checkpoint: ['after' => $step['last']], finished: false);
        }

        $order->markBuilt(suffix: $suffix);

        return new JobChunk(units: max(1, $units), checkpoint: null, finished: true, result: json_encode(['language' => $suffix, 'built' => true]));
    }
}

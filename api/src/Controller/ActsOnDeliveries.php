<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use DomainException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\Database\ParameterType;

/**
 * The deliveries of the shop's changes over the REST API, read and acted on as the Outgoing notifications screen reads
 * and acts on them (its list model, OutboundModel, and OutboundConsumers, the service its buttons call): the reading a
 * list request asks, Retry and Discard of a consumer's changes given up, Try again now on one change, and the Delete of
 * a finished one. A webhook's deliveries (v1/alfa/webhooks/:id/deliveries) and every consumer's (v1/alfa/outbound) both
 * act through here.
 *
 * @since  2.3.0
 */
trait ActsOnDeliveries
{
    /**
     * The sorts the list offers, by the name a request gives (the column's, with or without its table), as the screen's
     * columns and the webhook's tab do: rank is the screen's own (waiting first, then given up, then finished),
     * finished when the change was sent or given up.
     *
     * @since  2.3.0
     */
    private const DELIVERY_SORTS = ['id' => 'd.id', 'd.id' => 'd.id', 'created' => 'd.created', 'd.created' => 'd.created', 'rank' => 'rank', 'finished' => 'finished'];

    /**
     * The list's request read into the outgoing notifications' reading: filter[work] (running, waiting, attention,
     * finished), filter[search] (#id, product:<id>, order:<id> or a word), filter[date_start] and filter[date_end] (UTC,
     * over when the change was made), list[ordering] (id, created, rank or finished) and list[direction] (asc or desc).
     *
     * @param string $ordering The sort when the request names none.
     * @param string $direction Its direction, ASC or DESC.
     *
     * @throws Save When filter[work] is none of the states, or the sort is none the list offers (400).
     *
     * @since  2.3.0
     */
    protected function readDeliveriesRequest(string $ordering, string $direction): void
    {
        $this->boundListPage();

        $apiFilterInfo = $this->input->get('filter', [], 'array');

        if (\array_key_exists('work', $apiFilterInfo)) {
            $work = trim((string) RequestScalar::member($apiFilterInfo, 'work', 'STRING', 'filter'));

            if (!\in_array($work, TaskStaff::WORK_STATES, true)) {
                throw new Save('filter[work] must be one of ' . implode(', ', TaskStaff::WORK_STATES) . '.', 400);
            }

            $this->modelState->set('filter.work', $work);
        }

        foreach (['search', 'date_start', 'date_end'] as $name) {
            if (\array_key_exists($name, $apiFilterInfo)) {
                $this->modelState->set('filter.' . $name, trim((string) RequestScalar::member($apiFilterInfo, $name, 'STRING', 'filter')));
            }
        }

        // Every date bound of the API is UTC: a bound without a zone is a UTC time, a day the UTC day.
        $this->modelState->set('filter.date_zone', 'UTC');

        $apiListInfo = $this->input->get('list', [], 'array');
        $asked = \array_key_exists('ordering', $apiListInfo) ? trim((string) RequestScalar::member($apiListInfo, 'ordering', 'STRING', 'list')) : '';
        $sort = $asked === '' ? $ordering : (self::DELIVERY_SORTS[$asked] ?? null);

        if ($sort === null) {
            throw new Save('list[ordering] must be one of id, created, rank, finished.', 400);
        }

        $askedDirection = \array_key_exists('direction', $apiListInfo) ? strtoupper(trim((string) RequestScalar::member($apiListInfo, 'direction', 'STRING', 'list'))) : $direction;

        if (!\in_array($askedDirection, ['ASC', 'DESC'], true)) {
            throw new Save('list[direction] must be asc or desc.', 400);
        }

        $this->modelState->set('list.ordering', $sort);
        $this->modelState->set('list.direction', $askedDirection);
    }

    /**
     * Try again now on one change, as its row's button: a change given up goes back in the queue (or is discarded as
     * overtaken, a newer change of its product or a later change of its order having gone since); a change waiting out
     * its wait is sent with the next delivery, with its order's later changes that wait with it.
     *
     * @param int $deliveryId The change.
     *
     * @return array{code: string, title: string} meta.outcome: back, overtaken or due, and the screen's sentence.
     *
     * @throws RefusedException When the change no longer exists (404).
     * @throws Save When the change is neither given up nor waiting out a wait (409).
     *
     * @since  2.3.0
     */
    protected function tryDeliveryNow(int $deliveryId): array
    {
        try {
            $outcome = OutboundConsumers::retryRow(rowId: $deliveryId)['outcome'];
        } catch (DomainException $e) {
            throw RefusedException::notFound(code: 'not_found', sentence: Text::_('COM_ALFA_OUTBOUND_ROW_GONE'));
        }

        if ($outcome === OutboundConsumers::ROW_NOT_WAITING) {
            throw new Save(Text::sprintf('COM_ALFA_OUTBOUND_ROW_NOT_WAITING', $deliveryId), 409);
        }

        return [
            'code' => $outcome,
            'title' => Text::sprintf(match ($outcome) {
                OutboundConsumers::ROW_DUE => 'COM_ALFA_OUTBOUND_ROW_DUE',
                OutboundConsumers::ROW_BACK => 'COM_ALFA_OUTBOUND_ROW_BACK',
                default => 'COM_ALFA_OUTBOUND_ROW_OVERTAKEN',
            }, $deliveryId),
        ];
    }

    /**
     * Retry: a consumer's changes given up go back in the queue, their attempts reset, the oldest first and at most
     * {@see OutboundConsumers::RETRY_BATCH} a request; one overtaken is discarded instead.
     *
     * @param int $consumerId The consumer.
     *
     * @return array{back: int, overtaken: int, more: bool, title: string} meta.retry: how many went back, how many were
     *                                                                     overtaken, whether more remain, the sentence.
     *
     * @throws RefusedException When the consumer no longer exists (404).
     *
     * @since  2.3.0
     */
    protected function retryConsumer(int $consumerId): array
    {
        try {
            $result = OutboundConsumers::retryDead(id: $consumerId);
        } catch (DomainException $e) {
            throw RefusedException::notFound(code: 'not_found', sentence: Text::_('COM_ALFA_OUTBOUND_GONE'));
        }

        $title = Text::plural('COM_ALFA_OUTBOUND_RETRIED', $result['back']);

        if ($result['overtaken'] > 0) {
            $title .= ' ' . Text::plural('COM_ALFA_OUTBOUND_OVERTAKEN', $result['overtaken']);
        }

        if ($result['more']) {
            $title .= ' ' . Text::sprintf('COM_ALFA_API_WEBHOOK_RETRY_MORE', OutboundConsumers::RETRY_BATCH);
        }

        return ['back' => $result['back'], 'overtaken' => $result['overtaken'], 'more' => $result['more'], 'title' => $title];
    }

    /**
     * Discard: a consumer's changes given up are never sent and no longer counted, kept with the other finished changes
     * until their retention ends.
     *
     * @param int $consumerId The consumer.
     *
     * @return array{discarded: int, title: string} meta.discard: how many, and the screen's sentence.
     *
     * @throws RefusedException When the consumer no longer exists (404).
     *
     * @since  2.3.0
     */
    protected function discardConsumer(int $consumerId): array
    {
        try {
            $discarded = OutboundConsumers::discardDead(id: $consumerId);
        } catch (DomainException $e) {
            throw RefusedException::notFound(code: 'not_found', sentence: Text::_('COM_ALFA_OUTBOUND_GONE'));
        }

        return ['discarded' => $discarded, 'title' => Text::plural('COM_ALFA_OUTBOUND_DISCARDED', $discarded)];
    }

    /**
     * Delete one finished change (sent or discarded, or one no consumer takes), as the screen's Delete: 204. A change not
     * finished is kept.
     *
     * @param int $deliveryId The change.
     *
     * @throws Save When the change is not finished (409).
     *
     * @since  2.3.0
     */
    protected function deleteFinishedDelivery(int $deliveryId): void
    {
        if (OutboundConsumers::deleteFinished(ids: [$deliveryId])['deleted'] === 0) {
            throw new Save(Text::sprintf('COM_ALFA_API_WEBHOOK_DELIVERY_NOT_FINISHED', $deliveryId), 409);
        }

        $this->app->setHeader('status', '204', true);
    }

    /**
     * The consumer a change is or was owed to, or null when there is no such change.
     *
     * @param int $deliveryId The change.
     *
     * @since  2.3.0
     */
    protected function deliveryConsumer(int $deliveryId): ?int
    {
        if ($deliveryId <= 0) {
            return null;
        }

        $db = OutboundConsumers::db();
        $owner = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('consumer_id'))
                ->from($db->quoteName(OutboundFeed::DELIVERIES))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $deliveryId, ParameterType::INTEGER),
        )->loadResult();

        return $owner === null ? null : (int) $owner;
    }
}

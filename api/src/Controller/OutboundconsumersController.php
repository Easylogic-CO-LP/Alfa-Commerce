<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAccess;
use DomainException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;

/**
 * Who is told of the shop's changes, as the Outgoing notifications screen's card shows them and acts on them, with its
 * permission (Use Maintenance Tools) and through the service its buttons call (OutboundConsumers):
 *
 * - GET v1/alfa/outbound/consumers: every consumer, webhooks and the extensions that tell other systems, by name: its
 *   kind (webhook or plugin), the plugin (group.element) or the webhook's host, its topics, state (1 delivering, 0
 *   paused), how many changes wait (waiting) and how many were given up (dead), its last attempt (when, whether it was
 *   taken, what it answered, how long it took) and a redirect its address answered (fault_status, fault_location);
 * - GET v1/alfa/outbound/consumers/:id: one consumer;
 * - POST v1/alfa/outbound/consumers/:id/retry: Retry, its changes given up back in the queue, at most
 *   {@see OutboundConsumers::RETRY_BATCH} a request: the consumer, with meta.retry (back, overtaken, more, title);
 * - POST v1/alfa/outbound/consumers/:id/discard: Discard, its changes given up never sent: the consumer, with
 *   meta.discard (discarded, title);
 * - POST v1/alfa/outbound/consumers/:id/pause and .../resume: paused, nothing new is told to it and nothing waiting is
 *   sent or lost; resumed, what waits is sent in the background: the consumer, with meta.message (the screen's
 *   sentence).
 *
 * A webhook's address, topics and secret are v1/alfa/webhooks; a consumer's changes are v1/alfa/outbound/deliveries
 * ({@see OutbounddeliveriesController}).
 *
 * @since  2.3.0
 */
class OutboundconsumersController extends ApiController
{
    use HasApiGuards;
    use ActsOnDeliveries;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'outboundconsumers';

    /**
     * What each task asks: Use Maintenance Tools, as the screen and its buttons.
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'displayList', 'displayItem', 'retry', 'discard', 'pause', 'resume' => ApiTaskAccess::asks(TaskAccess::TOOLS_PERMISSION),
            default => null,
        };
    }

    /**
     * Every consumer, as the screen's card lists them.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        return $this->answer(data: array_map(self::published(...), OutboundConsumers::cardRows()));
    }

    /**
     * One consumer.
     *
     * @param int|null $id The consumer; the route's when null.
     *
     * @return static
     *
     * @throws RefusedException When there is no such consumer (404).
     *
     * @since  2.3.0
     */
    public function displayItem($id = null)
    {
        return $this->answer(data: $this->consumer(id: $id === null ? $this->routeId(name: 'id') : (int) $id));
    }

    /**
     * Retry ({@see ActsOnDeliveries::retryConsumer()}): the consumer, with meta.retry.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function retry()
    {
        $id = $this->routeId(name: 'id');
        $this->consumer(id: $id);
        $retry = $this->retryConsumer(consumerId: $id);
        $this->displayItem($id);
        $this->app->getDocument()->addMeta('retry', $retry);

        return $this;
    }

    /**
     * Discard ({@see ActsOnDeliveries::discardConsumer()}): the consumer, with meta.discard.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function discard()
    {
        $id = $this->routeId(name: 'id');
        $this->consumer(id: $id);
        $discard = $this->discardConsumer(consumerId: $id);
        $this->displayItem($id);
        $this->app->getDocument()->addMeta('discard', $discard);

        return $this;
    }

    /**
     * Pause: nothing new is told to the consumer until it is resumed; what waits stays.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function pause()
    {
        return $this->deliver(delivering: false, said: 'COM_ALFA_OUTBOUND_PAUSED_DONE');
    }

    /**
     * Resume: what waits is sent in the background.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function resume()
    {
        return $this->deliver(delivering: true, said: 'COM_ALFA_OUTBOUND_RESUMED_DONE');
    }

    /**
     * Pause or resume the route's consumer, as the card's button: the consumer, with meta.message.
     *
     * @param bool $delivering True to resume, false to pause.
     * @param string $said What the screen says after it.
     *
     * @return static
     *
     * @throws RefusedException When there is no such consumer (404).
     *
     * @since  2.3.0
     */
    private function deliver(bool $delivering, string $said)
    {
        $id = $this->routeId(name: 'id');
        $this->consumer(id: $id);

        try {
            OutboundConsumers::setDelivering(id: $id, delivering: $delivering);
        } catch (DomainException $e) {
            throw RefusedException::notFound(code: 'not_found', sentence: Text::_('COM_ALFA_OUTBOUND_GONE'));
        }

        $this->displayItem($id);
        $this->app->getDocument()->addMeta('message', Text::_($said));

        return $this;
    }

    /**
     * One consumer as the card shows it.
     *
     * @param int $id The consumer.
     *
     * @return array<string, mixed>
     *
     * @throws RefusedException When there is no such consumer (404).
     *
     * @since  2.3.0
     */
    private function consumer(int $id): array
    {
        foreach (OutboundConsumers::cardRows() as $row) {
            if ((int) $row['id'] === $id) {
                return self::published(row: $row);
            }
        }

        throw RefusedException::notFound(code: 'not_found', sentence: Text::_('COM_ALFA_OUTBOUND_GONE'));
    }

    /**
     * A card row as the API publishes it: what the card shows, by the API's names; what the last attempt answered in
     * the screen's words when it is one of the shop's sentences.
     *
     * @param array<string, mixed> $row The card's row ({@see OutboundConsumers::cardRows()}).
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private static function published(array $row): array
    {
        $plugin = $row['kind'] === OutboundConsumers::KIND_PLUGIN;
        $result = (string) $row['lastResult'];

        return [
            'id' => (int) $row['id'],
            'kind' => (string) $row['kind'],
            'plugin' => $plugin ? (string) $row['plugin'] : null,
            'host' => $plugin ? null : (string) $row['host'],
            'name' => (string) $row['name'],
            'topics' => array_values((array) $row['topics']),
            'state' => (int) $row['state'],
            'waiting' => (int) $row['waiting'],
            'dead' => (int) $row['dead'],
            'last_attempt_at' => $row['lastAttemptAt'] === '' ? null : (string) $row['lastAttemptAt'],
            'last_ok' => $row['lastOk'],
            'last_result' => $result === '' ? null : (str_starts_with($result, 'COM_ALFA_') ? Text::_($result) : $result),
            'last_duration_ms' => $row['lastDurationMs'],
            'fault_status' => $row['faultStatus'],
            'fault_location' => (string) $row['faultLocation'] === '' ? null : (string) $row['faultLocation'],
        ];
    }
}

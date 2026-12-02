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
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundFeed;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use DomainException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\Database\ParameterType;

/**
 * A webhook's deliveries over the REST API: each change the shop owes or owed the webhook's address, read as its
 * Deliveries tab reads them (the outgoing notifications' own reading pinned to the webhook), acted on as Outgoing
 * notifications acts on them:
 *
 * - GET v1/alfa/webhooks/:id/deliveries: newest first, filter[work] (running, waiting, attention, finished),
 *   filter[search] (#id, product:<id>, order:<id> or a word), filter[date_start] and filter[date_end] (UTC, over when the
 *   change was made), page[offset] and page[limit] (Webhooks: View, as the tab);
 * - GET v1/alfa/webhooks/:id/deliveries/:deliveryId: one change (Webhooks: View);
 * - POST v1/alfa/webhooks/:id/deliveries/:deliveryId/retry: Try again now on one change, given up or waiting out its
 *   wait (Use Maintenance Tools, as the button);
 * - POST v1/alfa/webhooks/:id/deliveries/retry: Retry, the changes given up back in the queue, at most
 *   {@see OutboundConsumers::RETRY_BATCH} a request (Use Maintenance Tools);
 * - POST v1/alfa/webhooks/:id/deliveries/discard: Discard, the changes given up never sent (Use Maintenance Tools);
 * - DELETE v1/alfa/webhooks/:id/deliveries/:deliveryId: Delete, a finished change (Use Maintenance Tools).
 *
 * Pause and Resume are the webhook's status (PATCH v1/alfa/webhooks/:id, state).
 *
 * @since  2.3.0
 */
class WebhookdeliveriesController extends ApiController
{
    use HasApiGuards {
        displayItem as private guardedDisplayItem;
    }
    use AnswersFromServices;
    use FindsWebhooks;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'webhookdeliveries';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'webhookdeliveries';

    /**
     * Gate this resource on the Webhooks section: a webhook's deliveries are its Deliveries tab.
     *
     * @since  2.3.0
     */
    protected function aclSection(): string
    {
        return 'webhooks';
    }

    /**
     * What each task asks: reading, Webhooks: View, as the Deliveries tab; acting, Use Maintenance Tools, as the
     * buttons of the tab and of Outgoing notifications.
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'displayList', 'displayItem' => ApiTaskAccess::asks($this->actionPermission(action: 'view')),
            'trynow', 'retry', 'discard', 'delete' => ApiTaskAccess::asks(TaskAccess::TOOLS_PERMISSION),
            default => null,
        };
    }

    /**
     * The webhook's deliveries, as its Deliveries tab lists them.
     *
     * @return static
     *
     * @throws Save When filter[work] is none of the states (400).
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        $this->pinWebhook(id: $this->routeId(name: 'id'));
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

        // Newest first, as the tab; list[ordering] id or created, list[direction] asc or desc.
        $apiListInfo = $this->input->get('list', [], 'array');
        $this->modelState->set('list.ordering', \array_key_exists('ordering', $apiListInfo) ? RequestScalar::member($apiListInfo, 'ordering', 'STRING', 'list') : 'd.id');
        $this->modelState->set('list.direction', \array_key_exists('direction', $apiListInfo) ? RequestScalar::member($apiListInfo, 'direction', 'STRING', 'list') : 'DESC');

        return parent::displayList();
    }

    /**
     * One change the webhook is or was owed.
     *
     * @param int|null $id The change; the route's when null.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayItem($id = null)
    {
        $webhookId = $this->routeId(name: 'id');
        $deliveryId = $id === null ? $this->routeId(name: 'deliveryId') : (int) $id;
        $this->pinWebhook(id: $webhookId);
        $this->requireDelivery(webhookId: $webhookId, deliveryId: $deliveryId);

        return $this->guardedDisplayItem($deliveryId);
    }

    /**
     * Try again now: a change given up goes back in the queue (or is discarded as overtaken, a newer change of its
     * product or a later change of its order having gone since); a change waiting out its wait is sent with the next
     * delivery, with its order's later changes that wait with it. The answer is the change, with meta.outcome: code
     * (back, overtaken or due) and title (the screen's sentence). A change in any other state answers 409.
     *
     * @return static
     *
     * @throws Save When the change is neither given up nor waiting out a wait (409).
     *
     * @since  2.3.0
     */
    public function trynow()
    {
        $webhookId = $this->routeId(name: 'id');
        $deliveryId = $this->routeId(name: 'deliveryId');
        $this->requireWebhook(id: $webhookId);
        $this->requireDelivery(webhookId: $webhookId, deliveryId: $deliveryId);

        try {
            $outcome = OutboundConsumers::retryRow(rowId: $deliveryId)['outcome'];
        } catch (DomainException $e) {
            throw new ResourceNotFound(Text::_('COM_ALFA_OUTBOUND_ROW_GONE'), 404, $e);
        }

        if ($outcome === OutboundConsumers::ROW_NOT_WAITING) {
            throw new Save(Text::sprintf('COM_ALFA_OUTBOUND_ROW_NOT_WAITING', $deliveryId), 409);
        }

        $this->displayItem($deliveryId);
        $this->app->getDocument()->addMeta('outcome', [
            'code' => $outcome,
            'title' => Text::sprintf($outcome === OutboundConsumers::ROW_DUE ? 'COM_ALFA_OUTBOUND_ROW_DUE'
                : ($outcome === OutboundConsumers::ROW_BACK ? 'COM_ALFA_OUTBOUND_ROW_BACK' : 'COM_ALFA_OUTBOUND_ROW_OVERTAKEN'), $deliveryId),
        ]);

        return $this;
    }

    /**
     * Retry: the webhook's changes given up go back in the queue, their attempts reset, the oldest first and at most
     * {@see OutboundConsumers::RETRY_BATCH} a request; one overtaken is discarded instead. The answer's meta.retry
     * says how many went back (back), how many were overtaken (overtaken), whether more remain (more) and the
     * screen's sentence (title).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function retry()
    {
        $webhookId = $this->routeId(name: 'id');
        $this->requireWebhook(id: $webhookId);
        $result = OutboundConsumers::retryDead(id: $webhookId);
        $title = Text::plural('COM_ALFA_OUTBOUND_RETRIED', $result['back']);

        if ($result['overtaken'] > 0) {
            $title .= ' ' . Text::plural('COM_ALFA_OUTBOUND_OVERTAKEN', $result['overtaken']);
        }

        if ($result['more']) {
            $title .= ' ' . Text::sprintf('COM_ALFA_API_WEBHOOK_RETRY_MORE', OutboundConsumers::RETRY_BATCH);
        }

        $this->app->getDocument()->addMeta('retry', ['back' => $result['back'], 'overtaken' => $result['overtaken'], 'more' => $result['more'], 'title' => $title]);
        $this->app->setHeader('status', '200', true);

        return $this;
    }

    /**
     * Discard: the webhook's changes given up are never sent and no longer counted, kept with the other finished
     * changes until their retention ends. The answer's meta.discard says how many (discarded) and the screen's
     * sentence (title).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function discard()
    {
        $webhookId = $this->routeId(name: 'id');
        $this->requireWebhook(id: $webhookId);
        $discarded = OutboundConsumers::discardDead(id: $webhookId);

        $this->app->getDocument()->addMeta('discard', ['discarded' => $discarded, 'title' => Text::plural('COM_ALFA_OUTBOUND_DISCARDED', $discarded)]);
        $this->app->setHeader('status', '200', true);

        return $this;
    }

    /**
     * Delete one finished change (sent or discarded), as Outgoing notifications' Delete: 204. A change not finished
     * answers 409 and stays.
     *
     * @param int|null $id Unused: the route names the change.
     *
     * @return void
     *
     * @throws Save When the change is not finished (409).
     *
     * @since  2.3.0
     */
    public function delete($id = null)
    {
        $webhookId = $this->routeId(name: 'id');
        $deliveryId = $this->routeId(name: 'deliveryId');
        $this->requireWebhook(id: $webhookId);
        $this->requireDelivery(webhookId: $webhookId, deliveryId: $deliveryId);

        if (OutboundConsumers::deleteFinished(ids: [$deliveryId])['deleted'] === 0) {
            throw new Save(Text::sprintf('COM_ALFA_API_WEBHOOK_DELIVERY_NOT_FINISHED', $deliveryId), 409);
        }

        $this->app->setHeader('status', '204', true);
    }

    /**
     * The list's reading pinned to the webhook, whatever the request's filters name: its changes only, a webhook's.
     *
     * @param int $id The webhook.
     *
     * @since  2.3.0
     */
    private function pinWebhook(int $id): void
    {
        $this->requireWebhook(id: $id);
        $this->modelState->set('webhook.id', $id);
        $this->modelState->set('filter.kind', $id);
        $this->modelState->set('filter.type', OutboundConsumers::KIND_WEBHOOK);
    }

    /**
     * Answer 404 unless the change is one the webhook is or was owed.
     *
     * @param int $webhookId The webhook.
     * @param int $deliveryId The change.
     *
     * @throws ResourceNotFound When it is not (404).
     *
     * @since  2.3.0
     */
    private function requireDelivery(int $webhookId, int $deliveryId): void
    {
        $db = OutboundConsumers::db();
        $owner = $deliveryId <= 0 ? null : $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('consumer_id'))
                ->from($db->quoteName(OutboundFeed::DELIVERIES))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $deliveryId, ParameterType::INTEGER),
        )->loadResult();

        if ($owner === null || (int) $owner !== $webhookId) {
            throw new ResourceNotFound(Text::sprintf('COM_ALFA_API_WEBHOOK_DELIVERY_NOT_FOUND', $deliveryId), 404);
        }
    }
}

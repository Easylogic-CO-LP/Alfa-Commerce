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
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * A webhook's deliveries over the REST API: each change the shop owes or owed the webhook's address, read as its
 * Deliveries tab reads them (the outgoing notifications' own reading pinned to the webhook), acted on as Outgoing
 * notifications acts on them ({@see ActsOnDeliveries}, which v1/alfa/outbound acts through too):
 *
 * - GET v1/alfa/webhooks/:id/deliveries: newest first, filter[work] (running, waiting, attention, finished),
 *   filter[search] (#id, product:<id>, order:<id> or a word), filter[date_start] and filter[date_end] (UTC, over when the
 *   change was made), list[ordering] (id, created, rank or finished) and list[direction], page[offset] and page[limit]
 *   (Webhooks: View, as the tab);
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
    use FindsWebhooks;
    use ActsOnDeliveries;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'webhookdeliveries';

    /**
     * The default view for the display method: the deliveries view every consumer's changes are answered by.
     *
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'outbounddeliveries';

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
     * The webhook's deliveries, as its Deliveries tab lists them: newest first.
     *
     * @return static
     *
     * @throws Save When a filter or the sort is none the list takes (400).
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        $this->pinWebhook(id: $this->routeId(name: 'id'));
        $this->readDeliveriesRequest(ordering: 'd.id', direction: 'DESC');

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

        // The record's model, chosen here and never by the caller (the guards clear any ?model=): the deliveries' own.
        $this->input->set('model', 'outbounddelivery');

        return $this->guardedDisplayItem($deliveryId);
    }

    /**
     * Try again now ({@see ActsOnDeliveries::tryDeliveryNow()}). The answer is the change, with meta.outcome: code
     * (back, overtaken or due) and title (the screen's sentence). A change in any other state answers 409.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function trynow()
    {
        $webhookId = $this->routeId(name: 'id');
        $deliveryId = $this->routeId(name: 'deliveryId');
        $this->requireWebhook(id: $webhookId);
        $this->requireDelivery(webhookId: $webhookId, deliveryId: $deliveryId);
        $outcome = $this->tryDeliveryNow(deliveryId: $deliveryId);

        $this->displayItem($deliveryId);
        $this->app->getDocument()->addMeta('outcome', $outcome);

        return $this;
    }

    /**
     * Retry: the webhook's changes given up back in the queue ({@see ActsOnDeliveries::retryConsumer()}); the answer's
     * meta.retry says how many went back (back), how many were overtaken (overtaken), whether more remain (more) and
     * the screen's sentence (title).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function retry()
    {
        $webhookId = $this->routeId(name: 'id');
        $this->requireWebhook(id: $webhookId);
        $this->app->getDocument()->addMeta('retry', $this->retryConsumer(consumerId: $webhookId));
        $this->app->setHeader('status', '200', true);

        return $this;
    }

    /**
     * Discard: the webhook's changes given up never sent ({@see ActsOnDeliveries::discardConsumer()}); the answer's
     * meta.discard says how many (discarded) and the screen's sentence (title).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function discard()
    {
        $webhookId = $this->routeId(name: 'id');
        $this->requireWebhook(id: $webhookId);
        $this->app->getDocument()->addMeta('discard', $this->discardConsumer(consumerId: $webhookId));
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
     * @since  2.3.0
     */
    public function delete($id = null)
    {
        $webhookId = $this->routeId(name: 'id');
        $deliveryId = $this->routeId(name: 'deliveryId');
        $this->requireWebhook(id: $webhookId);
        $this->requireDelivery(webhookId: $webhookId, deliveryId: $deliveryId);
        $this->deleteFinishedDelivery(deliveryId: $deliveryId);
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
     * @throws RefusedException When it is not (404).
     *
     * @since  2.3.0
     */
    private function requireDelivery(int $webhookId, int $deliveryId): void
    {
        if ($this->deliveryConsumer(deliveryId: $deliveryId) !== $webhookId) {
            throw RefusedException::notFound(code: 'not_found', sentence: Text::sprintf('COM_ALFA_API_WEBHOOK_DELIVERY_NOT_FOUND', $deliveryId));
        }
    }
}

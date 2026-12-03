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
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAccess;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * Every change the shop owes or owed the consumers of its changes (webhooks, and the extensions that tell other
 * systems), as the Outgoing notifications screen lists and acts on them, with its permission (Use Maintenance Tools)
 * and through its list model and its buttons' service ({@see ActsOnDeliveries}):
 *
 * - GET v1/alfa/outbound/deliveries: waiting first, then given up, then finished, newest first within each (rank, as
 *   the screen), filter[consumer] (a consumer's id), filter[kind] (webhook or plugin), filter[work] (running, waiting,
 *   attention, finished), filter[search] (#id, product:<id>, order:<id> or a word), filter[date_start] and
 *   filter[date_end] (UTC, over when the change was made), list[ordering] (id, created, rank or finished),
 *   list[direction], page[offset] and page[limit];
 * - GET v1/alfa/outbound/deliveries/:id: one change;
 * - POST v1/alfa/outbound/deliveries/:id/retry: Try again now on one change, given up or waiting out its wait: the
 *   change, with meta.outcome (code back, overtaken or due, and the screen's sentence); any other state 409;
 * - DELETE v1/alfa/outbound/deliveries/:id: Delete, a finished change (sent, discarded, or one no consumer takes): 204;
 *   any other 409, kept.
 *
 * A consumer's Retry, Discard, Pause and Resume are v1/alfa/outbound/consumers/:id/... ({@see OutboundconsumersController}).
 *
 * @since  2.3.0
 */
class OutbounddeliveriesController extends ApiController
{
    use HasApiGuards {
        displayItem as private guardedDisplayItem;
    }
    use ActsOnDeliveries;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'outbounddeliveries';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'outbounddeliveries';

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
            'displayList', 'displayItem', 'trynow', 'delete' => ApiTaskAccess::asks(TaskAccess::TOOLS_PERMISSION),
            default => null,
        };
    }

    /**
     * The changes, as the screen lists them.
     *
     * @return static
     *
     * @throws Save When a filter or the sort is none the list takes (400).
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        $apiFilterInfo = $this->input->get('filter', [], 'array');

        if (\array_key_exists('consumer', $apiFilterInfo)) {
            $consumer = RequestScalar::member($apiFilterInfo, 'consumer', 'INT', 'filter');

            if ((int) $consumer <= 0) {
                throw new Save('filter[consumer] must be a consumer\'s id.', 400);
            }

            // The list model's consumer filter, which its screen names filter.kind.
            $this->modelState->set('filter.kind', (int) $consumer);
        }

        if (\array_key_exists('kind', $apiFilterInfo)) {
            $kind = trim((string) RequestScalar::member($apiFilterInfo, 'kind', 'STRING', 'filter'));

            if (!\in_array($kind, [OutboundConsumers::KIND_WEBHOOK, OutboundConsumers::KIND_PLUGIN], true)) {
                throw new Save('filter[kind] must be ' . OutboundConsumers::KIND_WEBHOOK . ' or ' . OutboundConsumers::KIND_PLUGIN . '.', 400);
            }

            // The list model's kind filter, which its screen names filter.type.
            $this->modelState->set('filter.type', $kind);
        }

        $this->readDeliveriesRequest(ordering: 'rank', direction: 'ASC');

        // The list's model, chosen here and never by the caller (the guards clear any ?model=): the screen's.
        $this->input->set('model', 'outbound');

        return parent::displayList();
    }

    /**
     * One change.
     *
     * @param int|null $id The change; the route's when null.
     *
     * @return static
     *
     * @throws RefusedException When there is no such change (404).
     *
     * @since  2.3.0
     */
    public function displayItem($id = null)
    {
        $deliveryId = $id === null ? $this->routeId(name: 'id') : (int) $id;
        $this->requireDelivery(deliveryId: $deliveryId);

        // The record's model, chosen here and never by the caller (the guards clear any ?model=).
        $this->input->set('model', 'outbounddelivery');

        return $this->guardedDisplayItem($deliveryId);
    }

    /**
     * Try again now ({@see ActsOnDeliveries::tryDeliveryNow()}): the change, with meta.outcome.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function trynow()
    {
        $deliveryId = $this->routeId(name: 'id');
        $this->requireDelivery(deliveryId: $deliveryId);
        $outcome = $this->tryDeliveryNow(deliveryId: $deliveryId);

        $this->displayItem($deliveryId);
        $this->app->getDocument()->addMeta('outcome', $outcome);

        return $this;
    }

    /**
     * Delete one finished change ({@see ActsOnDeliveries::deleteFinishedDelivery()}): 204, or 409 and kept.
     *
     * @param int|null $id Unused: the route names the change.
     *
     * @return void
     *
     * @since  2.3.0
     */
    public function delete($id = null)
    {
        $deliveryId = $this->routeId(name: 'id');
        $this->requireDelivery(deliveryId: $deliveryId);
        $this->deleteFinishedDelivery(deliveryId: $deliveryId);
    }

    /**
     * Answer 404 unless there is such a change.
     *
     * @param int $deliveryId The change.
     *
     * @throws RefusedException When there is none (404).
     *
     * @since  2.3.0
     */
    private function requireDelivery(int $deliveryId): void
    {
        if ($this->deliveryConsumer(deliveryId: $deliveryId) === null) {
            throw RefusedException::notFound(code: 'not_found', sentence: Text::_('COM_ALFA_OUTBOUND_ROW_GONE'));
        }
    }
}

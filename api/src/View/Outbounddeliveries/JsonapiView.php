<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Outbounddeliveries;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundDelivery;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\JsonApiView as BaseApiView;

/**
 * The deliveries view: each change the shop owes or owed a consumer of its changes (a webhook's address, or an
 * extension that tells another system), as Outgoing notifications and a webhook's Deliveries tab show it: who it is
 * owed to, what it is about, its state, what the consumer answered, its tries and the next one, and what was sent.
 * Times are UTC.
 *
 * @since  2.3.0
 */
class JsonApiView extends BaseApiView
{
    /**
     * The fields of a change, the same in the list and the record.
     *
     * @var string[]
     * @since  2.3.0
     */
    private const FIELDS = [
        'id',
        // The consumer (a webhook's id is its consumer's) and its kind: webhook or plugin.
        'consumer_id',
        'consumer_kind',
        // stock, price, order.created, order.status or order.dispute.
        'topic',
        // The product (stock, price) or the order (the order topics); combination_id, the product's combination or null.
        'subject_id',
        'combination_id',
        // order.status: the status left and the status entered, from:to; order.dispute: the dispute and its state.
        'payload',
        // pending, sent, dead (given up), discarded or no_consumer; work: running, waiting, attention or finished.
        'state',
        'work',
        'attempts',
        'next_attempt_at',
        'last_error',
        'last_attempt_at',
        'last_duration_ms',
        'created',
        'sent_at',
        'dead_at',
        // The change as it was sent on its last hand-over; null before the first.
        'sent',
        // Whether Try again now applies: given up, or waiting out a wait after a failed attempt.
        'retriable',
    ];

    /**
     * The fields to render item in the documents
     *
     * @var array
     * @since  2.3.0
     */
    protected $fieldsToRenderItem = self::FIELDS;

    /**
     * The fields to render items in the documents
     *
     * @var array
     * @since  2.3.0
     */
    protected $fieldsToRenderList = self::FIELDS;

    /**
     * A change as the API publishes it.
     *
     * @param object|false $item The change, as the outgoing notifications' reading gives it.
     *
     * @return object|false
     *
     * @since  2.3.0
     */
    protected function prepareItem($item)
    {
        if (!\is_object($item) || (int) ($item->id ?? 0) <= 0) {
            return $item;
        }

        $state = (string) $item->state;
        $error = (string) $item->last_error;
        $sent = (string) ($item->sent_json ?? '');
        $merged = \in_array((string) $item->topic, OutboundTopics::MERGED, true);
        $time = static fn (mixed $at): ?string => $at === null || (string) $at === '' ? null : (string) $at;

        return (object) [
            'id' => (int) $item->id,
            'consumer_id' => (int) $item->consumer_id,
            'consumer_kind' => (string) $item->kind,
            'topic' => (string) $item->topic,
            'subject_id' => (int) $item->subject_id,
            'combination_id' => $merged && (int) $item->unit_id > 0 ? (int) $item->unit_id : null,
            'payload' => (string) $item->payload !== '' ? (string) $item->payload : null,
            'state' => $state,
            'work' => (string) $item->work,
            'attempts' => (int) $item->attempts,
            'next_attempt_at' => $time($item->next_attempt_at),
            'last_error' => $error === '' ? null : (str_starts_with($error, 'COM_ALFA_') ? Text::_($error) : $error),
            'last_attempt_at' => $time($item->last_attempt_at),
            'last_duration_ms' => $item->last_duration_ms === null ? null : (int) $item->last_duration_ms,
            'created' => $time($item->created),
            'sent_at' => $time($item->sent_at),
            'dead_at' => $time($item->dead_at),
            'sent' => $sent === '' ? null : json_decode($sent),
            'retriable' => $state === OutboundDelivery::STATE_DEAD
                || ($state === OutboundDelivery::STATE_PENDING && (int) $item->waits === 1 && $error !== ''),
        ];
    }
}

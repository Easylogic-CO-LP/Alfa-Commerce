<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Webhooks;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Model\WebhookModel;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundConsumers;
use Alfa\Component\Alfa\Administrator\Service\Outbound\OutboundTopics;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\JsonApiView as BaseApiView;

/**
 * The Webhooks view: a webhook as its screen keeps it, never its secret, which only the answer to the request that
 * made it carries ({@see WebhookModel::takeMadeSecret()}).
 *
 * @since  2.3.0
 */
class JsonApiView extends BaseApiView
{
    /**
     * The fields to render item in the documents
     *
     * @var array
     * @since  2.3.0
     */
    protected $fieldsToRenderItem = [
        'id',
        'name',
        'url',
        'topics',
        'state',
        'batch_size',
        // Whether a signing secret is set, and, in the answer to the request that made it only, the secret itself.
        'has_secret',
        'secret',
        // When the secret a New secret replaced stops signing beside it (UTC); null when none signs.
        'overlap_until',
        // The redirect its address answered, which holds its changes until it is saved or a test is taken; null when none.
        'fault_status',
        'fault_location',
        'waiting',
        'dead',
        'last_attempt_at',
        'last_ok',
        'last_result',
        'last_duration_ms',
        'created',
        'created_by',
        'modified',
        'modified_by',
    ];

    /**
     * The fields to render items in the documents
     *
     * @var array
     * @since  2.3.0
     */
    protected $fieldsToRenderList = [
        'id',
        'name',
        'url',
        'topics',
        'state',
        'waiting',
        'dead',
        'last_attempt_at',
        'last_ok',
        'last_result',
    ];

    /**
     * A webhook as the API publishes it: its topics a list, its figures numbers, its last answer in words, what it is
     * owed (the changes waiting and given up), and, in the answer to the request that made it, its secret.
     *
     * @param object|false $item The webhook.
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

        $id = (int) $item->id;
        $item->topics = OutboundTopics::parse(topics: \is_array($item->topics ?? null) ? $item->topics : (string) ($item->topics ?? ''));
        $item->state = (int) ($item->state ?? 0);
        $owed = isset($item->waiting, $item->dead) ? ['waiting' => $item->waiting, 'dead' => $item->dead] : OutboundConsumers::owed(id: $id);
        $item->waiting = (int) $owed['waiting'];
        $item->dead = (int) $owed['dead'];
        $item->last_ok = ($item->last_ok ?? null) === null ? null : (int) $item->last_ok === 1;
        $result = (string) ($item->last_result ?? '');
        $item->last_result = str_starts_with($result, 'COM_ALFA_') ? Text::_($result) : $result;

        foreach (['batch_size', 'last_duration_ms', 'fault_status', 'created_by', 'modified_by'] as $number) {
            if (property_exists($item, $number)) {
                $item->$number = $item->$number === null ? null : (int) $item->$number;
            }
        }

        foreach (['overlap_until', 'fault_location', 'last_attempt_at'] as $text) {
            if (property_exists($item, $text) && (string) $item->$text === '') {
                $item->$text = null;
            }
        }

        if (property_exists($item, 'has_secret')) {
            $item->has_secret = (bool) $item->has_secret;
        }

        $secret = WebhookModel::takeMadeSecret(id: $id);

        if ($secret !== null) {
            $item->secret = $secret;
        }

        return $item;
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Notifications;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;

/**
 * A notification's attributes in the REST API, as the bell shows it to its reader: the list and the answers of Mark
 * read and Dismiss.
 *
 * @since  2.3.0
 */
final class NotificationAttributes
{
    /**
     * A notification as the bell shows it to its reader.
     *
     * @param object $row The notification's row.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    public static function of(object $row): array
    {
        $link = NotificationHelper::safeUrl((string) ($row->url ?? ''));

        return [
            'id' => (int) $row->id,
            'severity' => (string) $row->severity,
            'group' => (string) $row->notify_group,
            'title' => NotificationText::title($row),
            'message' => NotificationText::message($row),
            'link' => $link !== '' && NotificationHelper::canUseLink(notification: $row) ? $link : null,
            'dismissible' => (int) $row->dismissible === 1,
            'created' => $row->created,
            'read' => $row->readed,
            'read_by' => $row->readed_by === null ? null : (int) $row->readed_by,
            'dismissed' => $row->dismissed,
            'expires' => $row->expires,
        ];
    }
}

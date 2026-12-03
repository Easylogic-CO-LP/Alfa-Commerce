<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\View\Notifications;

\defined('_JEXEC') or die;

use Joomla\CMS\MVC\View\JsonApiView as BaseApiView;

/**
 * The notifications of the bell and of its history, as the bell shows them: the title and the message in the reader's
 * language, the address it opens when the reader may follow it, its severity and group, whether it can be dismissed,
 * when it was made, read (and by whom) and dismissed, and when it goes.
 *
 * @since  2.3.0
 */
class JsonApiView extends BaseApiView
{
    /**
     * The fields of a notification.
     *
     * @var array
     * @since  2.3.0
     */
    protected $fieldsToRenderList = [
        'id',
        'severity',
        'group',
        'title',
        'message',
        'link',
        'dismissible',
        'created',
        'read',
        'read_by',
        'dismissed',
        'expires',
    ];

    /**
     * Each row of the list as the bell shows it.
     *
     * @param object $item The row.
     *
     * @return object
     *
     * @since  2.3.0
     */
    protected function prepareItem($item)
    {
        return (object) NotificationAttributes::of(row: $item);
    }
}

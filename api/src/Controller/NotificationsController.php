<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Api\View\Notifications\NotificationAttributes;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * The bell over the REST API, with its permissions: its notifications read (Notifications: View), and one marked
 * read or dismissed (Notifications: View and Mark read and dismiss), through the code its buttons run. A reader sees
 * and changes only the notifications meant for them.
 *
 * @since  2.3.0
 */
class NotificationsController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'notifications';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'notifications';

    /**
     * What each task asks, as the bell: reading Notifications: View; marking read and dismissing it and Mark read and
     * dismiss.
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'displayList' => ApiTaskAccess::asks(NotificationHelper::VIEW_ACTION),
            'markRead', 'dismiss' => ApiTaskAccess::asks(NotificationHelper::VIEW_ACTION, NotificationHelper::STATE_ACTION),
            default => null,
        };
    }

    /**
     * GET v1/alfa/notifications: the notifications the reader is shown, worst severity first, then the newest (the
     * bell's order), each as the bell shows it. filter[scope]: active (the bell, the default: not dismissed) or history
     * (every notification still kept, the dismissed ones too, as the history screen); filter[severity] (danger,
     * warning, info, success), filter[group], filter[read] (read or unread), filter[search] (words of the title or
     * the message). list[ordering] (id, severity, notify_group, created, readed, dismissed) and list[direction] order
     * it instead.
     *
     * @return static
     *
     * @throws Save When a filter is not one of its values (400).
     *
     * @since  2.3.0
     */
    public function displayList()
    {
        $this->boundListPage();

        $filters = $this->input->get('filter', [], 'array');
        $scope = (string) (RequestScalar::member($filters, 'scope', 'CMD', 'filter') ?? 'active');
        $read = (string) (RequestScalar::member($filters, 'read', 'CMD', 'filter') ?? '');

        if (!\in_array($scope, ['active', 'history'], true)) {
            throw new Save('filter[scope] must be active or history.', 400);
        }

        if (!\in_array($read, ['', 'read', 'unread'], true)) {
            throw new Save('filter[read] must be read or unread.', 400);
        }

        $this->modelState->set('filter.scope', $scope);
        $this->modelState->set('filter.read', $read);

        foreach (['severity' => 'CMD', 'group' => 'CMD', 'search' => 'STRING'] as $name => $type) {
            if (\array_key_exists($name, $filters)) {
                $this->modelState->set('filter.' . $name, RequestScalar::member($filters, $name, $type, 'filter'));
            }
        }

        $list = $this->input->get('list', [], 'array');

        foreach (['ordering', 'direction'] as $name) {
            if (\array_key_exists($name, $list)) {
                $this->modelState->set('list.' . $name, RequestScalar::member($list, $name, 'STRING', 'list'));
            }
        }

        // Who may see a row is part of the query, as the bell reads it, and set last: a request never widens it.
        $pairs = NotificationHelper::visiblePairs(user: $this->app->getIdentity());
        $this->modelState->set('filter.view_pairs', $pairs === null ? null : array_map('json_encode', $pairs));

        return parent::displayList();
    }

    /**
     * POST v1/alfa/notifications/:id/read: the bell's Mark read (NotificationHelper::markRead()), recorded with the
     * reader. Answers the notification. A notification the reader is not shown is 403, as the bell; one that does
     * not exist 404.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function markRead()
    {
        $row = $this->changeable();
        NotificationHelper::markRead(id: (int) $row->id, userId: (int) $this->app->getIdentity()->id);

        return $this->answer(data: NotificationAttributes::of(row: $this->row(id: (int) $row->id)));
    }

    /**
     * POST v1/alfa/notifications/:id/dismiss: the bell's Dismiss (NotificationHelper::dismiss()): the notification goes
     * to the history, kept there for the history's days. Answers it; one already dismissed is answered as it is.
     * Refused 409 for one that cannot be dismissed (it goes when what it reports is fixed; the bell offers no
     * Dismiss on it). A notification the reader is not shown is 403, as the bell; one that does not exist 404.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function dismiss()
    {
        $row = $this->changeable();

        if ((int) $row->dismissible !== 1) {
            return $this->refuse(refusals: [new Refusal(code: 'not_dismissible', sentence: Text::_('COM_ALFA_API_NOTIFICATION_NOT_DISMISSIBLE'), status: Refusal::CONFLICT)]);
        }

        NotificationHelper::dismiss(id: (int) $row->id);

        return $this->answer(data: NotificationAttributes::of(row: $this->row(id: (int) $row->id)));
    }

    /**
     * The notification the route names, when the reader may change it (NotificationHelper::changeable()).
     *
     * @throws ResourceNotFound When there is none (404).
     *
     * @since  2.3.0
     */
    private function changeable(): object
    {
        $row = NotificationHelper::changeable(id: $this->routeId(name: 'id'), user: $this->app->getIdentity());

        if ($row === null) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $row;
    }

    /**
     * A notification's whole row.
     *
     * @param int $id The notification.
     *
     * @throws ResourceNotFound When there is none (404).
     *
     * @since  2.3.0
     */
    private function row(int $id): object
    {
        $db = Factory::getContainer()->get('DatabaseDriver');
        $row = $db->setQuery('SELECT * FROM ' . $db->quoteName('#__alfa_notifications') . ' WHERE ' . $db->quoteName('id') . ' = ' . $id)->loadObject();

        if (!\is_object($row)) {
            throw new ResourceNotFound(Text::_('JLIB_APPLICATION_ERROR_RECORD'), 404);
        }

        return $row;
    }
}

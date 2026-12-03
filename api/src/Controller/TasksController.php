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
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskDocument;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Joomla\CMS\User\User;
use RuntimeException;
use Throwable;

/**
 * The Tasks controller: what a save left to the shop's background work, and that work.
 *
 * GET v1/alfa/tasks/{id} answers a task to its creator, and to anyone with the permission of its work (Tools for a
 * job, the orders view for an order's single); to anyone else, and for a task that is gone, 404, so a task's existence
 * is never revealed. GET v1/alfa/tasks lists every task for Tools, filtered by filter[state], filter[type] and
 * filter[owner]. POST v1/alfa/tasks/{id}/process works that job for up to 2 seconds (Tools only): 200 with the task
 * when it is no longer waiting, else 202 Accepted with Location and Retry-After.
 *
 * The Background screen's actions, each by TaskStaff::act() as the screen's buttons, for Tools: POST .../resend and
 * .../run-again (a failed or held single sent or run again for what it has not done: 201 with the new task),
 * .../resolve {"reason"}, .../retry (a failed job back in the queue) and .../cancel {"reason"} (an extension's job):
 * 200 with the task; meta.message is what the screen says. A refusal is the screen's sentence: 409 when the task is
 * no longer in a state the action takes or its work does not offer it, 422 at /reason when the reason is missing.
 * DELETE v1/alfa/tasks/{id} is the list's Delete: a finished entry (done, resolved or cancelled) goes, 204; any other
 * is kept, 409.
 *
 * @since  2.2.0
 */
class TasksController extends ApiController
{
    use HasApiGuards;

    /**
     * The seconds a caller of a job still waiting is asked to wait before it asks again: the endpoint's gap.
     *
     * @since  2.2.0
     */
    public const RETRY_AFTER_SECONDS = 5;

    /**
     * The code of each of TaskStaff's refusals, as an answer's error names it.
     *
     * @since  2.3.0
     */
    private const REFUSAL_CODES = [
        TaskStaff::REFUSED_GONE => 'not_failed_or_held',
        TaskStaff::REFUSED_NOT_OFFERED => 'not_offered',
        TaskStaff::REFUSED_NO_REASON => 'reason_required',
        TaskStaff::REFUSED_ACTIVE => 'job_active',
        TaskStaff::REFUSED_NOT_CANCELLABLE => 'not_cancellable',
    ];

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.2.0
     */
    protected $contentType = 'tasks';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  2.2.0
     */
    protected $default_view = 'tasks';

    /**
     * The list, for Tools only, a page at a time.
     *
     * @return static
     *
     * @since  2.2.0
     */
    public function displayList()
    {
        $filter = InputFilter::getInstance();
        $apiFilterInfo = $this->input->get('filter', [], 'array');

        foreach (['state', 'type', 'owner'] as $name) {
            $value = $apiFilterInfo[$name] ?? null;

            if (\is_string($value) && $value !== '') {
                $this->modelState->set('filter.' . $name, $filter->clean($value, 'CMD'));
            }
        }

        $this->boundListPage();

        // The list's model, chosen here and never by the caller (the guards clear any ?model=): the documents' list,
        // not the Background screen's, which reads the same rows for staff.
        $this->input->set('model', 'taskdocuments');

        return parent::displayList();
    }

    /**
     * One task, to whoever may read it; 404 to anyone else.
     *
     * @param int|null $id The task, or null for the route's.
     *
     * @return static
     *
     * @throws ResourceNotFound When there is no such task, or the caller may not read it.
     *
     * @since  2.2.0
     */
    public function displayItem($id = null)
    {
        $id ??= RequestScalar::int($this->input, 'id', 0);
        $this->readable(id: (int) $id);
        // The item's model, chosen here and never by the caller (the guards clear any ?model=): one named after the type
        // would share the state's "task" with this controller's own task, and never find its id.
        $this->input->set('model', 'taskdocument');

        return parent::displayItem((int) $id);
    }

    /**
     * Process now: a 2-second tick on this job, then the job.
     *
     * POST v1/alfa/tasks/{id}/process
     *
     * The answer is 200 with the task when it is no longer waiting or running (done, failed or resolved), and 202
     * Accepted with Location and Retry-After while it still is; a tick that could not run (maintenance, the runner
     * paused, another tick on it) leaves it waiting. A single is not processed: 409.
     *
     * @return static
     *
     * @throws ResourceNotFound When there is no such task, or the caller may not read it.
     * @throws NotAllowed When the caller may read it but may not use Tools.
     * @throws Save When it is a single (409).
     *
     * @since  2.2.0
     */
    public function process()
    {
        // On a POST the router puts the route's variables in the post bag, as for the order verbs.
        $id = RequestScalar::int($this->input->post, 'id', 0);
        $row = $this->toolsOn(id: $id);

        if ($row['type'] !== Tasks::TYPE_JOB) {
            throw new Save('Only a job can be processed; a single runs after the save that wrote it.', 409);
        }

        if (self::waiting(state: (string) $row['state'])) {
            // A job waiting out its backoff is made due first: the caller asked for it now.
            TaskStaff::dueNow(id: $id);
            Runner::tick(trigger: 'processnow', budgetMs: Runner::PROCESS_MS, onlyJob: $id);
            $row = TaskDocument::row(id: $id) ?? $row;
        }

        if (self::waiting(state: (string) $row['state'])) {
            // Location before the status: PHP answers 302 for a Location sent while the status is not 201 or 3xx, and
            // the status sent after it puts 202 back (the headers go out in the order they were set).
            $this->app->setHeader('Location', TaskDocument::path(id: $id), true);
            $this->app->setHeader('Retry-After', (string) self::RETRY_AFTER_SECONDS, true);
            $this->app->setHeader('status', '202', true);
        }

        return $this->displayItem($id);
    }

    /**
     * The Background screen's Resend: a failed or held e-mail sent again to the recipients not recorded as sent.
     *
     * POST v1/alfa/tasks/{id}/resend, no body. 201 with the new task, Location naming it.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function resend()
    {
        return $this->staffAction(action: 'resend', reasoned: false);
    }

    /**
     * The Background screen's Run again: a failed or held single run again for the parts not recorded as completed.
     *
     * POST v1/alfa/tasks/{id}/run-again, no body. 201 with the new task, Location naming it.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function runAgain()
    {
        return $this->staffAction(action: 'runAgain', reasoned: false);
    }

    /**
     * The Background screen's Mark resolved: a failed or held single, or a failed job, closed with no action.
     *
     * POST v1/alfa/tasks/{id}/resolve {"reason": "Sent by hand"}. 200 with the task.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function resolve()
    {
        return $this->staffAction(action: 'resolve', reasoned: true);
    }

    /**
     * The Background screen's Retry: a failed job back in the queue, its failures reset.
     *
     * POST v1/alfa/tasks/{id}/retry, no body. 200 with the job.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function retry()
    {
        return $this->staffAction(action: 'retry', reasoned: false);
    }

    /**
     * The Background screen's Cancel: an extension's job that waits or runs stopped, a waiting one at once, a running
     * one once its step has ended. Core's own work is never cancelled.
     *
     * POST v1/alfa/tasks/{id}/cancel {"reason": "Started by mistake"}. 200 with the job. No reason: 422 at /reason. Work
     * that cannot be cancelled now (finished, core's own, a task that runs, being started): 409 not_cancellable with
     * the sentence the screen shows (WorkCancel::refusal()).
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function cancel()
    {
        return $this->staffAction(action: 'cancel', reasoned: true);
    }

    /**
     * The Background list's Delete: a finished entry (done, resolved or cancelled) goes, by TaskStaff::deleteFinished()
     * as the list deletes the rows checked. 204; an entry that is not finished is kept, 409 with the list's sentence.
     *
     * DELETE v1/alfa/tasks/{id}
     *
     * @param int|null $id Not used: the route's id.
     *
     * @return static
     *
     * @throws ResourceNotFound When there is no such task, or the caller may not read it.
     * @throws NotAllowed When the caller may read it but may not use Tools.
     *
     * @since  2.3.0
     */
    public function delete($id = null)
    {
        $id = $this->routeId('id');
        $this->toolsOn(id: $id);

        try {
            $result = TaskStaff::deleteFinished(ids: [$id]);
        } catch (Throwable $e) {
            // Logged by deleteFinished().
            throw new RuntimeException(Text::_('COM_ALFA_TASKS_ACTION_ERROR'), 500, $e);
        }

        if ($result['deleted'] !== 1) {
            return $this->refuse([new Refusal(code: 'not_finished', sentence: Text::plural('COM_ALFA_TASKS_DELETE_KEPT', 1), status: Refusal::CONFLICT)]);
        }

        $this->app->setHeader('status', '204', true);

        return $this;
    }

    /**
     * What each task asks: the list is Tools', asked before it runs; one task, its processing and the screen's actions
     * are decided by the task's record (its creator, or the permission of its work), then processing and the actions
     * ask Tools too, so a task the caller may not read answers 404 whatever else the caller holds.
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'displayList' => ApiTaskAccess::asks(TaskAccess::TOOLS_PERMISSION),
            'displayItem' => ApiTaskAccess::perRecord(),
            'process', 'resend', 'runAgain', 'resolve', 'retry', 'cancel', 'delete' => ApiTaskAccess::perRecord(TaskAccess::TOOLS_PERMISSION),
            default => null,
        };
    }

    /**
     * One of the Background screen's actions on the route's task, by TaskStaff::act(): 200 with the task, or 201 with
     * the new one a resend or a run again made (Location naming it); meta.message is what the screen says. A refusal
     * answers the screen's sentence, 422 at /reason for a missing reason, 409 otherwise; an unexpected error, logged by
     * act(), 500 with the screen's sentence.
     *
     * @param string $action The action, as TaskStaff::act() takes it.
     * @param bool $reasoned Whether the action takes {"reason"}.
     *
     * @return static
     *
     * @throws ResourceNotFound When there is no such task, or the caller may not read it.
     * @throws NotAllowed When the caller may read it but may not use Tools.
     * @throws Save When a reasoned action's body is not a JSON object (422).
     *
     * @since  2.3.0
     */
    private function staffAction(string $action, bool $reasoned)
    {
        $id = $this->routeId('id');
        $this->toolsOn(id: $id);
        $reason = '';
        $warnings = [];

        if ($reasoned) {
            $body = $this->bodyObject('{"reason": "Sent by hand"}');
            $warnings = $this->unknownKeys($body, ['reason'], 'the body');

            if (\array_key_exists('reason', $body) && !\is_string($body['reason'])) {
                return $this->refuse([new Refusal(code: 'reason_not_text', sentence: 'reason must be a text.', pointer: '/reason')]);
            }

            $reason = (string) ($body['reason'] ?? '');
        }

        try {
            $acted = TaskStaff::act(action: $action, id: $id, userId: (int) $this->identity()->id, reason: $reason);
        } catch (Throwable $e) {
            if (!TaskStaff::isRefusal(e: $e)) {
                throw new RuntimeException(Text::_('COM_ALFA_TASKS_ACTION_ERROR'), 500, $e);
            }

            $noReason = $e->getCode() === TaskStaff::REFUSED_NO_REASON;

            return $this->refuse([new Refusal(
                code: self::REFUSAL_CODES[$e->getCode()] ?? 'refused',
                sentence: Text::_($e->getMessage()),
                pointer: $noReason ? '/reason' : '',
                status: $noReason ? Refusal::INVALID : Refusal::CONFLICT,
            )]);
        }

        $document = $this->app->getDocument();
        $document->addMeta('message', $acted['text']);

        if ($warnings !== []) {
            $document->addMeta('warnings', $warnings);
        }

        if ($acted['task'] !== $id) {
            // Location before the status: PHP answers 302 for a Location sent while the status is not 201 or 3xx.
            $this->app->setHeader('Location', TaskDocument::path(id: $acted['task']), true);
            $this->app->setHeader('status', '201', true);
        }

        return $this->displayItem($acted['task']);
    }

    /**
     * The task's row read as its record allows, then Tools, as processing and the screen's actions ask.
     *
     * @param int $id The task.
     *
     * @return array<string, mixed>
     *
     * @throws ResourceNotFound When there is no such task, or the caller may not read it.
     * @throws NotAllowed When the caller may read it but may not use Tools.
     *
     * @since  2.3.0
     */
    private function toolsOn(int $id): array
    {
        $row = $this->readable(id: $id);

        if (!TaskAccess::canUseTools(user: $this->identity())) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        return $row;
    }

    /**
     * The task's row when the caller may read it.
     *
     * @param int $id The task.
     *
     * @return array<string, mixed>
     *
     * @throws ResourceNotFound When there is no such task, or the caller may not read it: the same answer for both.
     *
     * @since  2.2.0
     */
    private function readable(int $id): array
    {
        $row = TaskDocument::row(id: $id);

        if ($row === null || !TaskAccess::canRead(row: $row, user: $this->identity())) {
            throw new ResourceNotFound('Task not found', 404);
        }

        return $row;
    }

    /**
     * Who asks: the API's signed-in user, or a guest when there is none.
     *
     * @since  2.2.0
     */
    private function identity(): User
    {
        return $this->app->getIdentity() ?? new User();
    }

    /**
     * Whether a job in this state still waits for work.
     *
     * @param string $state Its state.
     *
     * @since  2.2.0
     */
    private static function waiting(string $state): bool
    {
        return $state === Tasks::STATE_PENDING || $state === Tasks::STATE_RUNNING;
    }
}

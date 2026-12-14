<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\Enqueued;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Setup\SetupChecklistStore;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\CartRetentionJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\ReconciliationJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\SetupChecklistJob;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskDocument;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Throwable;

/**
 * The background checks staff ask for now, each by the code its button runs and asking what it asks: the orders list's
 * Recheck reconciliation, the carts list's Purge and the setup checklist's Check again. Each ask queues its job, or joins the one that waits or runs, due
 * now (TaskStaff::askNow()), and answers 202 with the task (Location names it, GET v1/alfa/tasks/{id} follows it).
 *
 * @since  3.0.0
 */
class ChecksController extends ApiController
{
    use HasApiGuards;

    /**
     * The answer of an ask is the task it queued or joined.
     *
     * @var string
     * @since  3.0.0
     */
    protected $contentType = 'tasks';

    /**
     * The view the answers use.
     *
     * @var string
     * @since  3.0.0
     */
    protected $default_view = 'tasks';

    /**
     * What each task asks, as its button: the reconciliation check Orders: View, the purge Carts: Delete, the setup
     * checklist entry to Alfa Commerce (core.manage), as its card.
     *
     * @param string $task The task.
     *
     * @since  3.0.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'reconciliation' => ApiTaskAccess::asks(AlfaHelper::permissionName(section: 'orders', action: 'view')),
            'purgeCarts' => ApiTaskAccess::asks(AlfaHelper::permissionName(section: 'carts', action: 'delete')),
            'setupChecklist' => ApiTaskAccess::asks('core.manage'),
            default => null,
        };
    }

    /**
     * POST v1/alfa/orders/reconciliation: the orders list's Recheck reconciliation. The orders the list's two attention
     * filters show are those the check keeps.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function reconciliation()
    {
        return $this->askNow(enqueue: static fn (): Enqueued => ReconciliationJob::enqueue(), label: 'COM_ALFA_TASKS_HANDLER_ORDER_RECONCILIATION', job: ReconciliationJob::NAME);
    }

    /**
     * POST v1/alfa/carts/purge: the carts list's Purge, the carts nobody has touched for longer than the retention period
     * (Options) deleted by the retention job, in bites.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function purgeCarts()
    {
        return $this->askNow(enqueue: static fn (): Enqueued => CartRetentionJob::enqueue(), label: 'COM_ALFA_TASKS_HANDLER_CART_RETENTION', job: CartRetentionJob::NAME);
    }

    /**
     * POST v1/alfa/setup/check: the setup checklist's Check again (SetupChecklistStore::checkNow(), as the card's
     * SetupHelper::checkAgain()). GET v1/alfa/setup reads the checklist once the task is done.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function setupChecklist()
    {
        return $this->askNow(enqueue: static fn (): Enqueued => SetupChecklistStore::checkNow(), label: 'COM_ALFA_TASKS_HANDLER_SETUP_CHECKLIST', job: SetupChecklistJob::NAME);
    }

    /**
     * Ask a job now, as its button does (TaskStaff::askNow()), and answer 202 with the task, meta.message saying
     * whether it was queued or joined. A job that could not be queued is logged and answered 500.
     *
     * @param callable(): Enqueued $enqueue The job's enqueue().
     * @param string $label The job's label (its policy's), for the sentence.
     * @param string $job The job's name, for the log.
     *
     * @return static
     *
     * @throws Save When the job could not be queued (500).
     *
     * @since  3.0.0
     */
    private function askNow(callable $enqueue, string $label, string $job)
    {
        try {
            $queued = TaskStaff::askNow(queued: $enqueue());
            $row = $queued->id > 0 ? TaskDocument::row(id: $queued->id) : null;
        } catch (Throwable $e) {
            Log::add('REST API: the job ' . $job . ' could not be queued: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');

            throw new Save(Text::sprintf('COM_ALFA_API_JOB_NOT_QUEUED', Text::_($label)), 500, $e);
        }

        if ($row === null) {
            Log::add('REST API: the job ' . $job . ' was not queued' . ($queued->reason !== '' ? ' (' . $queued->reason . ')' : '') . '.', Log::ERROR, 'com_alfa');

            throw new Save(Text::sprintf('COM_ALFA_API_JOB_NOT_QUEUED', Text::_($label)), 500);
        }

        $this->app->getDocument()->addMeta('message', Text::sprintf($queued->joined ? 'COM_ALFA_API_JOB_JOINED' : 'COM_ALFA_API_JOB_QUEUED', Text::_($label)));
        $this->answer(data: TaskDocument::fields(row: $row, withError: AlfaHelper::holds(permission: 'alfa.tools', user: $this->app->getIdentity())) + ['joined' => $queued->joined]);
        $this->acceptedFor(job: $queued->id);

        return $this;
    }
}

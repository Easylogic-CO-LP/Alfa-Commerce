<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\HasToolsAjaxTrait;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Card\CoreCardProvider;
use Alfa\Component\Alfa\Administrator\Service\Task\Runner;
use Alfa\Component\Alfa\Administrator\Service\Task\RunnerCronKey;
use Alfa\Component\Alfa\Administrator\Service\Task\RunnerTrigger;
use Alfa\Component\Alfa\Administrator\Service\Task\Tasks;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Alfa\Component\Alfa\Administrator\Service\Task\TickResult;
use Alfa\Component\Alfa\Administrator\View\Tools\HtmlView as ToolsHtmlView;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Throwable;
use UnexpectedValueException;

/**
 * The staff actions of the Background screen: Resend, Run again and Mark resolved on a failed or held single, Retry
 * and Mark resolved on a failed job, Cancel on an extension's job that waits or runs ({@see TaskStaff}), Delete on
 * finished entries; the progress page's call (process); and a new web-cron key (generateKey). Each is a POST with
 * the form token, by a user with the Tools permission. The actions go back to the Background screen with what
 * happened; process answers JSON; generateKey answers the Tools page with the new address, once.
 *
 * @since  2.1.4
 */
class TasksController extends BaseController
{
    use HasToolsAjaxTrait;

    /**
     * Where every action returns to: the Background screen.
     *
     * @since  2.3.0
     */
    private const PAGE = 'index.php?option=com_alfa&view=tasks';

    /**
     * Resend an e-mail to the recipients not recorded as sent.
     *
     * @since  2.1.4
     */
    public function resend(): void
    {
        $this->act(action: 'resend');
    }

    /**
     * Run a plugin's reaction again for the parts not recorded as completed.
     *
     * @since  2.1.4
     */
    public function runAgain(): void
    {
        $this->act(action: 'runAgain');
    }

    /**
     * Close a task with no action, with the reason given.
     *
     * @since  2.1.4
     */
    public function resolve(): void
    {
        $this->act(action: 'resolve', reason: RequestScalar::string($this->input->post, 'reason'));
    }

    /**
     * Put a failed job back in the queue, its failures reset.
     *
     * @since  2.2.0
     */
    public function retry(): void
    {
        $this->act(action: 'retry');
    }

    /**
     * Cancel an extension's job that waits or runs, with the reason given: a waiting one at once, a running one once
     * its step has ended.
     *
     * @since  2.3.0
     */
    public function cancel(): void
    {
        $this->act(action: 'cancel', reason: RequestScalar::string($this->input->post, 'reason'));
    }

    /**
     * The progress page's call: a 2-second tick on the job while it waits, then how far it is, as JSON. The session is
     * closed before the tick, so the same member of staff's other pages never wait for it. A job waiting out its
     * backoff is made due first, as staff asked. When the job has ended the answer carries its report, and the page
     * loads itself again so the list shows the row as it ended.
     *
     * The answer paces the page: retry_after is 0 while the tick worked the job and it still waits, and the endpoint's
     * gap (5 s) when the job could not be worked, with the reason and its line (another run holds it, a large job holds
     * the heavy slot, the runner is paused, maintenance, its last run failed, or busy).
     *
     * @since  2.2.0
     */
    public function process(): void
    {
        $this->ajaxGuard();

        if (strtoupper($this->input->getMethod()) !== 'POST') {
            $this->ajaxRespond([], false, Text::_('JINVALID_TOKEN_NOTICE'));

            return;
        }

        $id = RequestScalar::int($this->input->post, 'id');
        $job = TaskStaff::job(id: $id);
        $tick = null;

        if ($job !== null && self::waiting(state: $job['state'])) {
            TaskStaff::dueNow(id: $id);
            RunnerTrigger::closeSession();
            $tick = Runner::tick(trigger: 'progress', budgetMs: Runner::PROCESS_MS, onlyJob: $id);
            $job = TaskStaff::job(id: $id);
        }

        if ($job === null) {
            $this->ajaxRespond([], false, Text::_('COM_ALFA_TASKS_JOB_GONE'));

            return;
        }

        $finished = !self::waiting(state: $job['state']);
        $reason = $finished || ($tick !== null && $tick->chunks > 0) ? '' : self::waitReason(tick: $tick, heavy: $job['heavy']);

        $this->ajaxRespond([
            'state' => $job['state'],
            'stateText' => Text::_('COM_ALFA_TASKS_JOB_STATE_' . strtoupper($job['state'])),
            'percent' => $job['percent'],
            'text' => TaskStaff::unitsText(done: $job['done'], total: $job['total'], percent: $job['percent']),
            'error' => Tasks::errorText($job['error']),
            // What the job reports, printed in the card when the job ends.
            'report' => $finished ? implode(' ', $job['reportLines']) : '',
            'finished' => $finished,
            'retry_after' => $reason === '' ? 0 : Runner::ENDPOINT_GAP_SECONDS,
            'reason' => $reason,
            'waitText' => $reason === '' ? '' : Text::_('COM_ALFA_TASKS_PROGRESS_WAIT_' . strtoupper($reason)),
        ]);
    }

    /**
     * Delete the finished entries checked in the list: done, resolved or cancelled rows go; a row in any other state
     * is kept and the message says so. A POST with the form token, by a user with the Tools permission.
     *
     * @throws NotAllowed When the user may not use Tools.
     *
     * @since  2.3.0
     */
    public function delete(): void
    {
        $page = Route::_(self::PAGE, false);

        if (strtoupper($this->input->getMethod()) !== 'POST' || !$this->checkToken('post', false)) {
            $this->setRedirect($page, Text::_('JINVALID_TOKEN_NOTICE'), 'error');

            return;
        }

        if (!$this->app->getIdentity()->authorise('alfa.tools', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $ids = array_map('intval', (array) $this->input->post->get('cid', [], 'array'));

        try {
            $result = TaskStaff::deleteFinished(ids: $ids);
        } catch (Throwable) {
            // Logged by deleteFinished().
            $this->setRedirect($page, Text::_('COM_ALFA_TASKS_ACTION_ERROR'), 'error');

            return;
        }

        $message = Text::plural('COM_ALFA_TASKS_DELETED', $result['deleted']);

        if ($result['kept'] > 0) {
            $message .= ' ' . Text::plural('COM_ALFA_TASKS_DELETE_KEPT', $result['kept']);
        }

        $this->setRedirect($page, $message, $result['kept'] > 0 ? 'warning' : 'success');
    }

    /**
     * The Dashboard's background-work card, drawn by its own layout from the one source of its data
     * (CoreCardProvider::backgroundWork()), as JSON {html}: the staff kick swaps it in after each of its ticks while the
     * card is on the page, so the card follows the job without a reload. Its html holds no
     * [data-background-card] when there is nothing left to show. A POST with the form token, by a user with the
     * Tools permission.
     *
     * @since  2.2.0
     */
    public function backgroundCard(): void
    {
        $this->ajaxGuard();

        if (strtoupper($this->input->getMethod()) !== 'POST') {
            $this->ajaxRespond([], false, Text::_('JINVALID_TOKEN_NOTICE'));

            return;
        }

        $this->ajaxRespond([
            'html' => LayoutHelper::render(
                CoreCardProvider::BACKGROUND_LAYOUT,
                ['title' => CoreCardProvider::BACKGROUND_TITLE, 'data' => CoreCardProvider::backgroundWork()],
                null,
                ['component' => 'com_alfa', 'client' => 1],
            ),
        ]);
    }

    /**
     * Why a tick did not work the job: paused, maintenance, leased (another tick holds it), heavy (another job holds the
     * heavy slot), retry (its chunk failed and waits for its retry) or busy.
     *
     * @param TickResult|null $tick The tick, or null when none ran.
     * @param bool $heavy Whether the job is heavy.
     *
     * @since  2.2.0
     */
    private static function waitReason(?TickResult $tick, bool $heavy): string
    {
        return match (true) {
            $tick === null => 'busy',
            $tick->refused === 'paused', $tick->refused === 'maintenance' => $tick->refused,
            $tick->stoppedBy === 'elsewhere' => 'leased',
            $tick->failed > 0 => 'retry',
            $tick->jobs === 0 && $heavy => 'heavy',
            default => 'busy',
        };
    }

    /**
     * Make a new web-cron key, which stops the old one, and answer the Tools page with the full address in it: the one
     * time it is seen. The key is never put in a message, the session or a log.
     *
     * @throws NotAllowed When the user may not use Tools.
     *
     * @since  2.2.0
     */
    public function generateKey(): void
    {
        $app = WebApp::of($this->app);

        $page = Route::_('index.php?option=com_alfa&view=tools', false) . '#tasks';

        if (strtoupper($this->input->getMethod()) !== 'POST' || !$this->checkToken('post', false)) {
            $this->setRedirect($page, Text::_('JINVALID_TOKEN_NOTICE'), 'error');

            return;
        }

        $user = $app->getIdentity();

        if (!$user->authorise('alfa.tools', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $key = RunnerCronKey::generate();
        Tasks::log(entry: 'The web-cron key was replaced by user ' . (int) $user->id . '.', priority: Log::INFO);
        $this->input->set('view', 'tools');
        $this->input->set('layout', 'default');
        // The view display() then renders is this one: it carries the key for this answer only.
        $view = $this->getView('tools', $app->getDocument()->getType(), '', ['base_path' => $this->basePath, 'layout' => 'default']);

        if (!$view instanceof ToolsHtmlView) {
            throw new UnexpectedValueException('The Tools page is drawn by ' . get_debug_type($view) . ', which shows no key.');
        }

        $view->newCronKey = $key;
        $this->display();
    }

    /**
     * The token of a POST and the Tools permission, then the action by TaskStaff::act(), then back to the Background
     * screen with what it says: a refusal's sentence as a warning, an unexpected error (logged there) as an error.
     *
     * @param string $action The action, as TaskStaff::act() takes it.
     * @param string $reason Why, for resolve and cancel.
     *
     * @throws NotAllowed When the user may not use Tools.
     *
     * @since  2.1.4
     */
    private function act(string $action, string $reason = ''): void
    {
        $page = Route::_(self::PAGE, false);

        if (strtoupper($this->input->getMethod()) !== 'POST' || !$this->checkToken('post', false)) {
            $this->setRedirect($page, Text::_('JINVALID_TOKEN_NOTICE'), 'error');

            return;
        }

        $user = $this->app->getIdentity();

        if (!$user->authorise('alfa.tools', 'com_alfa')) {
            throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $id = RequestScalar::int($this->input->post, 'id');

        try {
            $this->setRedirect($page, TaskStaff::act(action: $action, id: $id, userId: (int) $user->id, reason: $reason)['text'], 'success');
        } catch (Throwable $e) {
            $refused = TaskStaff::isRefusal(e: $e);
            $this->setRedirect($page, Text::_($refused ? $e->getMessage() : 'COM_ALFA_TASKS_ACTION_ERROR'), $refused ? 'warning' : 'error');
        }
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

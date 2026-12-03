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
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Model\PriceauditModel;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAudit;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\CartRetentionJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\PriceAuditJob;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\ReconciliationJob;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskDocument;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskStaff;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Throwable;

/**
 * The background checks staff ask for now, each by the code its button runs and asking what it asks: the orders list's
 * Recheck reconciliation, the carts list's Purge, and the price check's Check again with the check's stored result.
 * Each ask queues its job, or joins the one that waits or runs, due now (TaskStaff::askNow()), and answers 202 with the
 * task (Location names it, GET v1/alfa/tasks/{id} follows it).
 *
 * @since  2.3.0
 */
class ChecksController extends ApiController
{
    use HasApiGuards;

    /**
     * The answer of an ask is the task it queued or joined.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'tasks';

    /**
     * The view the answers use.
     *
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'tasks';

    /**
     * What each task asks, as its button: the reconciliation check Orders: View, the purge Carts: Delete, the price
     * check and its result Super User (core.admin).
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'reconciliation' => ApiTaskAccess::asks(AlfaHelper::permissionName(section: 'orders', action: 'view')),
            'purgeCarts' => ApiTaskAccess::asks(AlfaHelper::permissionName(section: 'carts', action: 'delete')),
            'priceAudit', 'priceAuditReport' => ApiTaskAccess::asks('core.admin'),
            default => null,
        };
    }

    /**
     * POST v1/alfa/orders/reconciliation: the orders list's Recheck reconciliation. The orders the list's two attention
     * filters show are those the check keeps.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function reconciliation()
    {
        return $this->askNow(enqueue: static fn (): Enqueued => ReconciliationJob::enqueue(), label: 'COM_ALFA_TASKS_HANDLER_ORDER_RECONCILIATION');
    }

    /**
     * POST v1/alfa/carts/purge: the carts list's Purge, the carts nobody has touched for longer than the retention period
     * (Options) deleted by the retention job, in bites.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function purgeCarts()
    {
        return $this->askNow(enqueue: static fn (): Enqueued => CartRetentionJob::enqueue(), label: 'COM_ALFA_TASKS_HANDLER_CART_RETENTION');
    }

    /**
     * POST v1/alfa/priceaudit/check: the price check's Check again. GET v1/alfa/priceaudit reads its result once the
     * task is done.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function priceAudit()
    {
        return $this->askNow(enqueue: static fn (): Enqueued => PriceAuditJob::enqueue(), label: 'COM_ALFA_TASKS_HANDLER_PRICE_AUDIT');
    }

    /**
     * GET v1/alfa/priceaudit[?section=&limitstart=&limit=]: the price check page, the stored result of the check's last
     * complete run (PriceauditModel, the page's). Where the check stands: state (never, running, complete, stale,
     * failed), finished_at, the count of each section, stale_since, the job running (its task), the failure of the
     * last run, next_run_at and scheduled; then each section's findings, a page of rows (each product by id, name and
     * sku, each rule by id and name) with its total, start and limit. Every section gives its first page; the section
     * named gives the page limitstart asks. limit is the page's rows, the site's list limit by default.
     *
     * @return static
     *
     * @throws Save 400 for a section that is not one of the check's.
     *
     * @since  2.3.0
     */
    public function priceAuditReport()
    {
        $section = (string) RequestScalar::read($this->input, 'section', '', 'cmd');

        if ($section !== '' && !\in_array($section, PriceAudit::SECTIONS, true)) {
            throw new Save('section: one of ' . implode(', ', PriceAudit::SECTIONS) . '.', 400);
        }

        $model = Models::of($this->getModel('Priceaudit', 'Administrator', ['ignore_request' => true]), PriceauditModel::class);
        $status = $model->getStatus();
        $limit = max(1, (int) RequestScalar::read($this->input, 'limit', (int) $this->app->get('list_limit', 20), 'int'));
        $start = max(0, (int) RequestScalar::read($this->input, 'limitstart', 0, 'int'));
        $summary = \is_array($status['summary'] ?? null) ? $status['summary'] : null;
        $sections = [];

        if ($summary !== null) {
            foreach (PriceAudit::SECTIONS as $key) {
                $sections[$key] = $model->getPage(section: $key, start: $key === $section ? $start : 0, limit: $limit);
            }
        }

        $job = \is_array($status['job'] ?? null) ? $status['job'] : null;
        // The answer is the check's, not a task's.
        $this->contentType = 'priceaudit';

        return $this->answer(data: [
            'id' => 1,
            'state' => (string) $status['state'],
            'finished_at' => $summary['finished_at'] ?? null,
            'counts' => $summary !== null ? PriceAudit::counts(summary: $summary) : null,
            'stale_since' => $status['stale_since'] ?? null,
            'job' => $job === null ? null : ['id' => (int) $job['id'], 'state' => (string) $job['state'], 'percent' => (int) $job['percent'], 'task' => TaskDocument::path(id: (int) $job['id'])],
            'failure' => (string) $status['failure'] !== '' ? (string) $status['failure'] : null,
            'next_run_at' => $status['next_run_at'] ?? null,
            'scheduled' => (bool) $status['scheduled'],
            'sections' => $sections,
        ]);
    }

    /**
     * Ask a job now, as its button does (TaskStaff::askNow()), and answer 202 with the task, meta.message saying
     * whether it was queued or joined. A job that could not be queued is logged and answered 500.
     *
     * @param callable(): Enqueued $enqueue The job's enqueue().
     * @param string $label The job's label (its policy's), for the sentence.
     *
     * @return static
     *
     * @throws Save When the job could not be queued (500).
     *
     * @since  2.3.0
     */
    private function askNow(callable $enqueue, string $label)
    {
        try {
            $queued = TaskStaff::askNow(queued: $enqueue());
            $row = $queued->id > 0 ? TaskDocument::row(id: $queued->id) : null;
        } catch (Throwable $e) {
            Log::add('REST API: ' . Text::_($label) . ' could not be queued: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');

            throw new Save(Text::sprintf('COM_ALFA_API_JOB_NOT_QUEUED', Text::_($label)), 500, $e);
        }

        if ($row === null) {
            Log::add('REST API: ' . Text::_($label) . ' was not queued' . ($queued->reason !== '' ? ' (' . $queued->reason . ')' : '') . '.', Log::ERROR, 'com_alfa');

            throw new Save(Text::sprintf('COM_ALFA_API_JOB_NOT_QUEUED', Text::_($label)), 500);
        }

        $this->app->getDocument()->addMeta('message', Text::sprintf($queued->joined ? 'COM_ALFA_API_JOB_JOINED' : 'COM_ALFA_API_JOB_QUEUED', Text::_($label)));
        // Location before the status: PHP answers 302 for a Location sent while the status is not 201 or 3xx.
        $this->app->setHeader('Location', TaskDocument::path(id: $queued->id), true);

        return $this->answer(
            data: TaskDocument::fields(row: $row, withError: AlfaHelper::holds(permission: 'alfa.tools', user: $this->app->getIdentity())) + ['joined' => $queued->joined],
            status: 202,
        );
    }
}

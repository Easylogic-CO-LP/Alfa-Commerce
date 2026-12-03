<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Model\PriceauditModel;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAudit;
use Alfa\Component\Alfa\Administrator\Service\Pricing\PriceAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;
use Throwable;

/**
 * The price check (Tools > Maintenance, Check prices) over the REST API, as its page reads it and with its page's
 * permission (Super User), from the result its job keeps (PriceAuditStore) and through the code its Check again runs:
 *
 * - GET v1/alfa/priceaudit: where the check stands: state (never, running, complete, stale, failed), checked_at (the
 *   moment the last complete result judged the prices at, UTC), finished_at, sections (each section's findings count
 *   and facts, in the page's order), stale_since (prices or rules changed after it), job (the run waiting or running:
 *   id, state, starts_at), failure (why the last run failed), next_run_at and scheduled (the schedule's next run);
 * - GET v1/alfa/priceaudit/findings?filter[section]=unpriced: one section's findings, the products and rules named in
 *   the reader's language, a page at a time (page[offset], page[limit]), meta.total the section's count;
 * - POST v1/alfa/priceaudit/recheck: Check again: the check due now, or the run already waiting or running joined;
 *   202 with where the check stands, Location naming the run's task, meta.message the page's sentence.
 *
 * @since  2.3.0
 */
class PriceauditController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'priceaudit';

    /**
     * What each task asks: Super User, as the page and its button.
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'displayItem', 'findings', 'recheck' => ApiTaskAccess::asks('core.admin'),
            default => null,
        };
    }

    /**
     * Where the check stands.
     *
     * @param int|null $id Unused: there is one check.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayItem($id = null)
    {
        return $this->answer(data: self::published(status: $this->model()->getStatus()));
    }

    /**
     * One section's findings, a page at a time.
     *
     * @return static
     *
     * @throws Save When filter[section] is none of the check's sections (400).
     *
     * @since  2.3.0
     */
    public function findings()
    {
        $section = trim((string) ($this->input->get('filter', [], 'array')['section'] ?? ''));

        if (!\in_array($section, PriceAudit::SECTIONS, true)) {
            throw new Save('filter[section] must be one of ' . implode(', ', PriceAudit::SECTIONS) . '.', 400);
        }

        $this->boundListPage();
        $page = $this->input->get('page', [], 'array');
        $found = $this->model()->getPage(section: $section, start: (int) $page['offset'], limit: (int) $page['limit']);
        $rows = [];

        foreach ($found['rows'] as $index => $row) {
            // A finding has no id of its own: its section and its place in the section name it.
            $rows[] = ['id' => $section . ':' . ($found['start'] + $index + 1), 'section' => $section] + $row;
        }

        $this->answer(data: $rows);
        $this->app->getDocument()->addMeta('total', $found['total']);

        return $this;
    }

    /**
     * Check again ({@see StoredResult::checkNow()}): 202 with where the check stands, Location naming the run.
     *
     * @return static
     *
     * @throws Save When the check could not be queued (500), logged as the page logs it.
     *
     * @since  2.3.0
     */
    public function recheck()
    {
        try {
            $queued = PriceAuditStore::checkNow();
        } catch (Throwable $e) {
            Log::add('Price check: the check could not be queued: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');

            throw new Save(Text::_('COM_ALFA_PRICE_AUDIT_RECHECK_FAILED'), 500, $e);
        }

        $this->answer(data: self::published(status: $this->model()->getStatus()), status: 202);
        $this->app->getDocument()->addMeta('message', Text::_($queued->joined ? 'COM_ALFA_PRICE_AUDIT_RECHECK_JOINED' : 'COM_ALFA_PRICE_AUDIT_RECHECK_QUEUED'));
        // Location before the status: PHP answers 302 for a Location sent while the status is not 201 or 3xx, and the
        // status set after it puts 202 back (the headers go out in the order they were set).
        $this->app->setHeader('Location', TaskDocument::path(id: $queued->id), true);
        $this->app->setHeader('status', '202', true);

        return $this;
    }

    /**
     * The page's model, which reads the stored result.
     *
     * @since  2.3.0
     */
    private function model(): PriceauditModel
    {
        return Models::of($this->factory->createModel('Priceaudit', 'Administrator', ['ignore_request' => true]), PriceauditModel::class);
    }

    /**
     * Where the check stands, as the API publishes it.
     *
     * @param array $status PriceAuditStore::status().
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private static function published(array $status): array
    {
        $summary = \is_array($status['summary'] ?? null) ? $status['summary'] : null;
        $job = \is_array($status['job'] ?? null) ? $status['job'] : null;
        $sections = [];

        foreach (PriceAudit::SECTIONS as $section) {
            if ($summary !== null && \is_array($summary['sections'][$section] ?? null)) {
                $sections[$section] = $summary['sections'][$section];
            }
        }

        return [
            'id' => PriceAuditStore::key(),
            'state' => (string) $status['state'],
            'checked_at' => $summary === null ? null : (string) $summary['now'],
            'finished_at' => $summary === null ? null : ($summary['finished_at'] ?? null),
            'sections' => $summary === null ? null : (object) $sections,
            'stale_since' => $status['stale_since'] ?? null,
            'job' => $job === null ? null : ['id' => (int) ($job['id'] ?? 0), 'state' => (string) ($job['state'] ?? ''), 'starts_at' => StoredResult::startsAt(status: $status)],
            'failure' => (string) $status['failure'] === '' ? null : (string) $status['failure'],
            'next_run_at' => $status['next_run_at'] ?? null,
            'scheduled' => (bool) $status['scheduled'],
        ];
    }
}

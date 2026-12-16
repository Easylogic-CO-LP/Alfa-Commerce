<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * The answers of a REST controller that reads a result a background check keeps ({@see StoredResult}: the price check,
 * the stock check, the Dashboard's checks): where it stands, its sections, and one section's findings a page at a time.
 * For a controller that uses {@see HasApiGuards}.
 *
 * @since  3.0.0
 */
trait AnswersStoredResults
{
    /**
     * Where a stored result stands, as the API publishes it: state (never, running, complete, stale, failed),
     * checked_at (the moment the last complete result read the shop at, UTC), finished_at, stale_since (the shop
     * changed after it), job (the run waiting or running: id, state, starts_at), failure (why the last run failed),
     * next_run_at and scheduled (the schedule's next run).
     *
     * @param string $key The result's key, its id.
     * @param array $status Its status ({@see StoredResult::status()}).
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    protected static function storedStatus(string $key, array $status): array
    {
        $summary = \is_array($status['summary'] ?? null) ? $status['summary'] : null;
        $job = \is_array($status['job'] ?? null) ? $status['job'] : null;

        return [
            'id' => $key,
            'state' => (string) $status['state'],
            'checked_at' => $summary === null ? null : (string) $summary['now'],
            'finished_at' => $summary === null ? null : ($summary['finished_at'] ?? null),
            'stale_since' => $status['stale_since'] ?? null,
            'job' => $job === null ? null : ['id' => (int) ($job['id'] ?? 0), 'state' => (string) ($job['state'] ?? ''), 'starts_at' => StoredResult::startsAt(status: $status)],
            'failure' => (string) ($status['failure'] ?? '') === '' ? null : (string) $status['failure'],
            'next_run_at' => $status['next_run_at'] ?? null,
            'scheduled' => (bool) ($status['scheduled'] ?? false),
        ];
    }

    /**
     * Each section's count and facts as the last complete result keeps them, in the check's order; null before one is
     * kept.
     *
     * @param array $status The status ({@see StoredResult::status()}).
     * @param list<string> $sections The check's sections, in its page's order.
     *
     * @since  3.0.0
     */
    protected static function storedSections(array $status, array $sections): ?object
    {
        $summary = \is_array($status['summary'] ?? null) ? $status['summary'] : null;

        if ($summary === null) {
            return null;
        }

        $kept = [];

        foreach ($sections as $section) {
            if (\is_array($summary['sections'][$section] ?? null)) {
                $kept[$section] = $summary['sections'][$section];
            }
        }

        return (object) $kept;
    }

    /**
     * One section's findings (filter[section]), a page at a time (page[offset], page[limit]), meta.total the section's
     * count. A finding has no id of its own: its section and its place in the section name it (unpriced:3).
     *
     * @param list<string> $sections The check's sections.
     * @param callable(string, int, int): array{rows: list<array>, total: int, start: int} $page The page model's read:
     *                                                                                           the section, the start
     *                                                                                           and the limit.
     *
     * @return static
     *
     * @throws Save When filter[section] is none of the check's sections (400).
     *
     * @since  3.0.0
     */
    protected function storedFindings(array $sections, callable $page)
    {
        $section = trim((string) ($this->input->get('filter', [], 'array')['section'] ?? ''));

        if (!\in_array($section, $sections, true)) {
            throw new Save('filter[section] must be one of ' . implode(', ', $sections) . '.', 400);
        }

        $this->boundListPage();
        $asked = $this->input->get('page', [], 'array');
        $found = $page($section, (int) $asked['offset'], (int) $asked['limit']);
        $rows = [];

        foreach ($found['rows'] as $index => $row) {
            $rows[] = ['id' => $section . ':' . ($found['start'] + $index + 1), 'section' => $section] + $row;
        }

        $this->answer(data: $rows);
        $this->app->getDocument()->addMeta('total', $found['total']);

        return $this;
    }
}

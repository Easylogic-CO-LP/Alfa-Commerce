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
    use AnswersStoredResults;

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
        return $this->storedFindings(sections: PriceAudit::SECTIONS, page: fn (string $section, int $start, int $limit): array => $this->model()->getPage(section: $section, start: $start, limit: $limit));
    }

    /**
     * Check again ({@see PriceAuditStore::checkNow()}): 202 with where the check stands, Location naming the run.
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
        $this->acceptedFor(job: $queued->id);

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
     * Where the check stands, as the API publishes it, with each section's findings count and facts.
     *
     * @param array $status PriceAuditStore::status().
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    private static function published(array $status): array
    {
        return self::storedStatus(key: PriceAuditStore::key(), status: $status) + ['sections' => self::storedSections(status: $status, sections: PriceAudit::SECTIONS)];
    }
}

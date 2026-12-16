<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Model\InventoryauditModel;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAuditActions;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditStore;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;

/**
 * The stock check (the inventory audit page) over the REST API, with its page's permission (Super User): the result its
 * job keeps (StockAuditStore) and the audited actions of its page, through the code its buttons run
 * (InventoryAuditActions):
 *
 * - GET v1/alfa/inventoryaudit: where the check stands (state, checked_at, finished_at, sections with each one's count
 *   and facts, stale_since, job, failure, next_run_at, scheduled);
 * - GET v1/alfa/inventoryaudit/findings?filter[section]=physical_mismatch: one section's findings, a page at a time,
 *   meta.total the section's count;
 * - POST v1/alfa/inventoryaudit/recheck: Check again, 202 with where the check stands, Location naming the run's task;
 * - POST v1/alfa/inventoryaudit/repair {"item_id": 12}: Repair figures of one product;
 * - POST v1/alfa/inventoryaudit/repair-all {"section": "physical_mismatch"} or {"item_ids": [12, 14]}: Repair figures of
 *   every product a section lists, or of the products named; a section, and more products than a request repairs
 *   itself, 202 with the job (Location its task);
 * - POST v1/alfa/inventoryaudit/write-off {"item_id": 12, "combination_id": 0, "reason": "..."}: Write off the stock of
 *   a stock identity kept only for order history;
 * - POST v1/alfa/inventoryaudit/resolve-line {"line_id": 7, "action": "bind_unit", "combination_id": 31, "reason": "...",
 *   "supersedes": 4}: Resolve an order line's stock identity (historical_parent or bind_unit; supersedes for a
 *   correction);
 * - POST v1/alfa/inventoryaudit/serve-first {"order_id": 9, "reason": "..."}: Serve an order first.
 *
 * Each action answers what it did with the page's sentence (meta.message); a refusal, with nothing written, 422 at the
 * value it names or 409 for the shop's state, in the page's words.
 *
 * @since  3.0.0
 */
class InventoryauditController extends ApiController
{
    use HasApiGuards;
    use AnswersStoredResults;

    /**
     * The content type of the item.
     *
     * @var string
     * @since  3.0.0
     */
    protected $contentType = 'inventoryaudit';

    /**
     * What each task asks: Super User, as the page and its buttons.
     *
     * @param string $task The task.
     *
     * @since  3.0.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'displayItem', 'findings', 'recheck', 'repair', 'repairAll', 'writeOff', 'resolveLine', 'serveFirst' => ApiTaskAccess::asks('core.admin'),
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
     * @since  3.0.0
     */
    public function displayItem($id = null)
    {
        return $this->answer(data: $this->published());
    }

    /**
     * One section's findings, a page at a time.
     *
     * @return static
     *
     * @throws Save When filter[section] is none of the check's sections (400).
     *
     * @since  3.0.0
     */
    public function findings()
    {
        return $this->storedFindings(sections: StockAuditStore::sections(), page: fn (string $section, int $start, int $limit): array => $this->model()->getPage(section: $section, start: $start, limit: $limit));
    }

    /**
     * Check again ({@see InventoryAuditActions::checkAgain()}): 202 with where the check stands, Location naming the run.
     *
     * @return static
     *
     * @throws Save When the check could not be queued (500), logged.
     *
     * @since  3.0.0
     */
    public function recheck()
    {
        $queued = InventoryAuditActions::checkAgain();

        if ($queued === null) {
            throw new Save(Text::_('COM_ALFA_STOCK_AUDIT_RECHECK_FAILED'), 500);
        }

        $this->answer(data: $this->published());
        $this->app->getDocument()->addMeta('message', Text::_($queued->joined ? 'COM_ALFA_STOCK_AUDIT_RECHECK_JOINED' : 'COM_ALFA_STOCK_AUDIT_RECHECK_QUEUED'));
        $this->acceptedFor(job: $queued->id);

        return $this;
    }

    /**
     * Repair figures of one product ({@see InventoryAuditActions::repair()}).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function repair()
    {
        return $this->act(example: '{"item_id": 12}', keys: ['item_id'], call: static function (InventoryAuditActions $actions, array $body): array {
            $done = $actions->repair(itemId: self::id(body: $body, key: 'item_id'));

            return ['id' => $done['item_id']] + $done;
        });
    }

    /**
     * Repair figures of every product a section lists, or of the products named ({@see InventoryAuditActions::repairAll()}):
     * 202 with the job when it runs in the background.
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function repairAll()
    {
        $job = null;
        $this->act(example: '{"section": "physical_mismatch"}', keys: ['section', 'item_ids'], call: static function (InventoryAuditActions $actions, array $body) use (&$job): array {
            $section = $body['section'] ?? null;
            $itemIds = $body['item_ids'] ?? null;

            if (($section === null) === ($itemIds === null)) {
                throw RefusedException::invalid(code: 'invalid', sentence: 'send a section of the check, {"section": "physical_mismatch"}, or the products, {"item_ids": [12, 14]}, one of the two.');
            }

            if ($section !== null && (!\is_string($section) || trim($section) === '')) {
                throw RefusedException::invalid(code: 'invalid', sentence: 'send a section of the check, as GET v1/alfa/inventoryaudit names them.', pointer: '/section');
            }

            if ($itemIds !== null && (!\is_array($itemIds) || !array_is_list($itemIds) || array_filter($itemIds, static fn (mixed $id): bool => !\is_int($id) || $id <= 0) !== [])) {
                throw RefusedException::invalid(code: 'invalid', sentence: 'send the ids of the products, [12, 14].', pointer: '/item_ids');
            }

            $done = $actions->repairAll(section: $section === null ? '' : trim($section), itemIds: $itemIds ?? []);
            $job = $done['job'];

            return ['id' => $section === null ? 'products' : trim($section)] + $done;
        });

        // Set only when the repair was asked for: a refusal leaves it null.
        if ($job !== null) {
            $this->acceptedFor(job: $job);
        }

        return $this;
    }

    /**
     * Write off the stock of a stock identity kept only for order history ({@see InventoryAuditActions::writeOff()}).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function writeOff()
    {
        return $this->act(example: '{"item_id": 12, "combination_id": 0, "reason": "Counted none left"}', keys: ['item_id', 'combination_id', 'reason'], call: static function (InventoryAuditActions $actions, array $body): array {
            $itemId = self::id(body: $body, key: 'item_id');
            $combinationId = self::id(body: $body, key: 'combination_id', zero: true);

            return ['id' => $itemId . ':' . $combinationId, 'item_id' => $itemId, 'combination_id' => $combinationId]
                + $actions->writeOff(itemId: $itemId, combinationId: $combinationId, reason: self::reason(body: $body));
        });
    }

    /**
     * Resolve an order line's stock identity ({@see InventoryAuditActions::resolveLine()}).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function resolveLine()
    {
        $example = '{"line_id": 7, "action": "bind_unit", "combination_id": 31, "reason": "Sold as the blue one"}';

        return $this->act(example: $example, keys: ['line_id', 'action', 'combination_id', 'reason', 'supersedes'], call: static function (InventoryAuditActions $actions, array $body): array {
            $action = $body['action'] ?? null;

            if (!\is_string($action)) {
                throw RefusedException::invalid(code: 'invalid', sentence: 'send historical_parent (the line moves the product\'s own stock) or bind_unit (a combination of the same product, with combination_id).', pointer: '/action');
            }

            $supersedes = \array_key_exists('supersedes', $body) && $body['supersedes'] !== null ? self::id(body: $body, key: 'supersedes') : null;
            $done = $actions->resolveLine(
                lineId: self::id(body: $body, key: 'line_id'),
                action: $action,
                combinationId: self::id(body: $body, key: 'combination_id', zero: true),
                reason: self::reason(body: $body),
                supersedes: $supersedes,
            );

            return ['id' => $done['resolution_id']] + $done;
        });
    }

    /**
     * Serve an order first ({@see InventoryAuditActions::serveFirst()}).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function serveFirst()
    {
        return $this->act(example: '{"order_id": 9, "reason": "Promised for Friday"}', keys: ['order_id', 'reason'], call: static function (InventoryAuditActions $actions, array $body): array {
            $orderId = self::id(body: $body, key: 'order_id');

            return ['id' => $orderId, 'order_id' => $orderId] + $actions->serveFirst(orderId: $orderId, reason: self::reason(body: $body));
        });
    }

    /**
     * Run an action on the body sent and answer what it did, its sentence in meta.message; a refusal at its pointer.
     *
     * @param string $example A body the route takes.
     * @param list<string> $keys The keys it takes.
     * @param callable(InventoryAuditActions, array): array $call The action.
     *
     * @return static
     *
     * @throws RefusedException When the action is refused: the request's values 422 at their pointer, the stock's state
     *                          409.
     * @throws Save When the action fails (500, {@see self::attempt()}).
     *
     * @since  3.0.0
     */
    private function act(string $example, array $keys, callable $call)
    {
        $body = $this->bodyObject(example: $example);
        $warnings = $this->unknownKeys(body: $body, keys: $keys, what: 'this action');

        $done = $this->attempt(
            work: fn (): array => $call(new InventoryAuditActions(userId: (int) $this->app->getIdentity()->id), $body),
            what: 'An action of the inventory audit was not finished over REST',
            category: 'com_alfa.inventory',
        );

        $message = (string) $done['message'];
        unset($done['message']);
        $this->answer(data: $done, warnings: $warnings);
        $this->app->getDocument()->addMeta('message', $message);

        return $this;
    }

    /**
     * An id the body sends: a whole number above 0 (or 0 where it means the product itself).
     *
     * @param array $body The body.
     * @param string $key Its key.
     * @param bool $zero Whether 0 is taken (a combination: 0 for the product itself), and the key may be left out.
     *
     * @throws RefusedException When it is not (422 at its pointer).
     *
     * @since  3.0.0
     */
    private static function id(array $body, string $key, bool $zero = false): int
    {
        $id = $body[$key] ?? ($zero ? 0 : null);

        if (!\is_int($id) || $id < ($zero ? 0 : 1)) {
            throw RefusedException::invalid(code: 'invalid', sentence: $zero ? 'send an id, or 0 for the product itself.' : 'send an id.', pointer: '/' . $key);
        }

        return $id;
    }

    /**
     * The reason the body sends, as typed; the action judges it.
     *
     * @param array $body The body.
     *
     * @throws RefusedException When it is not text (422 at /reason).
     *
     * @since  3.0.0
     */
    private static function reason(array $body): string
    {
        $reason = $body['reason'] ?? '';

        if (!\is_string($reason)) {
            throw new RefusedException(new Refusal(code: 'invalid', sentence: 'send the reason as text.', pointer: '/reason'));
        }

        return $reason;
    }

    /**
     * Where the check stands, as the API publishes it, with each section's findings count and facts.
     *
     * @return array<string, mixed>
     *
     * @since  3.0.0
     */
    private function published(): array
    {
        $status = $this->model()->getStatus();

        return self::storedStatus(key: StockAuditStore::key(), status: $status) + ['sections' => self::storedSections(status: $status, sections: StockAuditStore::sections())];
    }

    /**
     * The page's model, which reads the stored result.
     *
     * @since  3.0.0
     */
    private function model(): InventoryauditModel
    {
        return Models::of($this->factory->createModel('Inventoryaudit', 'Administrator', ['ignore_request' => true]), InventoryauditModel::class);
    }
}

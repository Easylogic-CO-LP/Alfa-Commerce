<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Inventory;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Background\Enqueued;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\Models;
use Alfa\Component\Alfa\Administrator\Helper\MysqlError;
use Alfa\Component\Alfa\Administrator\Model\InventoryauditModel;
use Alfa\Component\Alfa\Administrator\Service\Refusal;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\StockRepairJob;
use InvalidArgumentException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use RuntimeException;
use Throwable;

/**
 * The audited actions of the stock check (the inventory audit page), for the page and the REST API alike: Repair
 * figures of one product, of a selection or of a whole section; Write off the stock of a stock identity kept only for
 * order history; Resolve an order line's stock identity; Serve an order first; and Check again. Each runs the inventory
 * service's command under the operator, tries at once what the command queued again, has the check run again after
 * a change, and answers what it did with the page's sentence in plain words (the page escapes it, since a message is
 * shown as HTML and the names in it are text administrators typed).
 *
 * A refusal, with nothing written, is a {@see RefusedException}: the page shows its sentence, the REST API answers its
 * status at its pointer. A value the request must send is refused at its pointer (422): a reason of 1 to 255
 * characters, a product or an order line that exists, a section the check has; the shop's state standing in the way
 * (stock still reserved, open order lines relying on the stock, a stock identity still offered for sale, a resolution
 * changed since it was read, the stock held by another stock change at that moment) is a conflict (409). Anything else
 * the command throws (a database failure) is not a refusal and is thrown as it came.
 *
 * Who may: a Super User, which the page and the routes ask before calling here.
 *
 * @since  2.3.0
 */
final class InventoryAuditActions
{
    /**
     * The source type a repair is recorded under.
     *
     * @var string
     *
     * @since  2.3.0
     */
    public const REPAIR_SOURCE = 'inventory_repair';

    /**
     * The most characters of a reason the inventory service records.
     *
     * @since  2.3.0
     */
    public const REASON_MAX = 255;

    /**
     * The refusals of a line resolution: where in the request each one is, and whether it is the request's (422) or the
     * shop's state (409).
     *
     * @var array<string, array{0: string, 1: int}>
     *
     * @since  2.3.0
     */
    private const LINE_REFUSALS = [
        InventoryLineResolutionException::REASON_REQUIRED => ['/reason', Refusal::INVALID],
        InventoryLineResolutionException::ACTION_UNKNOWN => ['/action', Refusal::INVALID],
        InventoryLineResolutionException::LINE_GONE => ['/line_id', Refusal::INVALID],
        InventoryLineResolutionException::TARGET_NOT_UNIT => ['/combination_id', Refusal::INVALID],
        InventoryLineResolutionException::RESOLUTION_CHANGED => ['/supersedes', Refusal::CONFLICT],
    ];

    /**
     * @param int $userId The operator, a Super User.
     *
     * @since  2.3.0
     */
    public function __construct(private readonly int $userId)
    {
    }

    /**
     * Repair one product's stock figures from its stock records: its figures and its combinations' set to what the
     * records say, and its units kept from sale while they were broken offered for sale again. The stock records are
     * not changed. The check runs again after.
     *
     * @param int $itemId The product.
     *
     * @return array{item_id: int, operation_id: string, corrected: int, released: int, message: string}
     *
     * @throws RefusedException When the product does not exist (422 at /item_id) or the repair is refused (409).
     *
     * @since  2.3.0
     */
    public function repair(int $itemId): array
    {
        try {
            $result = $this->reconcile(itemId: $itemId);
        } catch (RuntimeException $e) {
            throw self::refused(e: $e, pointer: '/item_id', words: self::words(e: $e)) ?? $e;
        }

        $corrected = \count($result['corrections']);
        $released = (int) $result['holds_released'];
        $message = $corrected > 0
            ? Text::sprintf('COM_ALFA_INVENTORY_AUDIT_REPAIR_DONE', $itemId, (string) $result['operation_id'], $corrected)
            : Text::sprintf('COM_ALFA_INVENTORY_AUDIT_REPAIR_NOTHING', $itemId, (string) $result['operation_id']);

        if ($released > 0) {
            $message .= ' ' . Text::sprintf('COM_ALFA_INVENTORY_AUDIT_RECONCILE_HOLDS_RELEASED', $released);
        }

        self::checkAgain();

        return ['item_id' => $itemId, 'operation_id' => (string) $result['operation_id'], 'corrected' => $corrected, 'released' => $released, 'message' => $message];
    }

    /**
     * Repair the stock figures of every product a section of the check lists, or of the products named, one after the
     * other: each repair is the one of {@see self::repair()}, in its own transaction and recorded by itself, so what was
     * done before a refusal stands, and the run stops at the first refusal or failure, naming the product it stopped at
     * and why (stopped, a run answered, not a refusal: what was repaired before stands). A whole
     * section, and more products than a request repairs itself ({@see StockRepairJob::INLINE_MAX}), are repaired by
     * the same rule in the background: the job is answered, joining one already waiting.
     *
     * @param string $section A section of the check, or '' for the products named.
     * @param list<int> $itemIds The products, when no section is named.
     *
     * @return array{job: ?int, joined: bool, repaired: int, corrected: int, released: int, total: int, stopped_at: ?int, refusal: ?string, message: string, stopped: bool}
     *
     * @throws RefusedException For a section the check does not have (422 at /section), no product (422 at /item_ids), or
     *                          more products than a job holds (422 at /item_ids).
     *
     * @since  2.3.0
     */
    public function repairAll(string $section, array $itemIds): array
    {
        $none = ['job' => null, 'joined' => false, 'repaired' => 0, 'corrected' => 0, 'released' => 0, 'total' => 0, 'stopped_at' => null, 'refusal' => null, 'stopped' => false];

        if ($section !== '') {
            if (!\in_array($section, StockRepairJob::SECTIONS, true)) {
                throw RefusedException::invalid(code: 'invalid', sentence: Text::_('COM_ALFA_INVENTORY_AUDIT_REPAIR_ALL_NONE'), pointer: '/section');
            }

            $queued = StockRepairJob::enqueueSection(section: $section, userId: $this->userId);

            return ['job' => $queued->id, 'joined' => $queued->joined, 'message' => Text::_($queued->joined ? 'COM_ALFA_INVENTORY_AUDIT_REPAIR_ALL_JOINED' : 'COM_ALFA_INVENTORY_AUDIT_REPAIR_ALL_QUEUED')] + $none;
        }

        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds), static fn (int $id): bool => $id > 0)));

        if ($itemIds === []) {
            throw RefusedException::invalid(code: 'invalid', sentence: Text::_('COM_ALFA_INVENTORY_AUDIT_REPAIR_ALL_NONE'), pointer: '/item_ids');
        }

        if (\count($itemIds) > StockRepairJob::INLINE_MAX) {
            try {
                $queued = StockRepairJob::enqueue(itemIds: $itemIds, userId: $this->userId);
            } catch (InvalidArgumentException) {
                // More products than a job's data holds: the section itself is the way to ask for all of them.
                throw RefusedException::invalid(code: 'too_many', sentence: Text::_('COM_ALFA_INVENTORY_AUDIT_REPAIR_ALL_TOO_MANY'), pointer: '/item_ids');
            }

            return ['job' => $queued->id, 'joined' => $queued->joined, 'total' => \count($itemIds), 'message' => Text::_($queued->joined ? 'COM_ALFA_INVENTORY_AUDIT_REPAIR_ALL_JOINED' : 'COM_ALFA_INVENTORY_AUDIT_REPAIR_ALL_QUEUED')] + $none;
        }

        $done = ['total' => \count($itemIds)] + $none;

        foreach ($itemIds as $itemId) {
            try {
                $result = $this->reconcile(itemId: $itemId);
            } catch (RuntimeException $e) {
                // The first refusal or failure ends the run, as it ends the job's.
                $refusal = self::words(e: $e);

                if ($done['repaired'] > 0) {
                    self::checkAgain();
                }

                return ['stopped_at' => $itemId, 'refusal' => $refusal, 'stopped' => true, 'message' => Text::sprintf('COM_ALFA_INVENTORY_AUDIT_REPAIR_ALL_STOPPED', $itemId, $done['repaired'], $done['total'], $done['corrected'], $refusal)] + $done;
            }

            $done['repaired']++;
            $done['corrected'] += \count($result['corrections']);
            $done['released'] += (int) $result['holds_released'];
        }

        self::checkAgain();

        return ['message' => Text::sprintf('COM_ALFA_INVENTORY_AUDIT_REPAIR_ALL_DONE', $done['repaired'], $done['corrected'], $done['released'])] + $done;
    }

    /**
     * Write off the stock held on one stock identity kept only for order history (the product itself of a product with
     * combinations, an archived combination, any stock identity of an archived product): set to zero by adjustments
     * carrying the reason, recorded exactly as typed. The check runs again after.
     *
     * @param int $itemId The product.
     * @param int $combinationId The combination, 0 for the product itself.
     * @param string $reason Why.
     *
     * @return array{operation_id: string, rows: int, written_off: float, message: string}
     *
     * @throws RefusedException Without a reason (422 at /reason), for a stock identity that does not exist (422 at
     *                          /item_id or /combination_id), or while its stock is still offered for sale, reserved,
     *                          claimed or relied on by open order lines (409).
     *
     * @since  2.3.0
     */
    public function writeOff(int $itemId, int $combinationId, string $reason): array
    {
        $reason = self::reason(reason: $reason, required: 'COM_ALFA_INVENTORY_AUDIT_WRITEOFF_REASON_REQUIRED');
        $unit = InventoryUnitException::labelFor(itemId: $itemId, combinationId: $combinationId);

        try {
            $result = (new InventoryService())->writeOffStock(
                itemId: $itemId,
                combinationId: $combinationId,
                reason: $reason,
                context: new InventoryContext(userId: $this->userId, note: $reason),
            );
        } catch (InventoryUnitRetirementException $e) {
            throw RefusedException::conflict(code: 'stock_claimed', sentence: Text::sprintf(
                'COM_ALFA_INVENTORY_AUDIT_WRITEOFF_REFUSED_CLAIMS',
                $unit,
                InventoryAvailabilityService::formatQuantity(value: $e->reserved),
                $e->activeReservations,
                $e->pendingEffects,
            ));
        } catch (InventoryOpenLinesException $e) {
            throw RefusedException::conflict(code: 'open_lines', sentence: Text::sprintf(
                'COM_ALFA_INVENTORY_AUDIT_WRITEOFF_REFUSED_OPEN_LINES',
                InventoryUnitException::labelFor(itemId: $e->itemId, combinationId: $e->combinationId),
                \count($e->lines),
                InventoryauditModel::openLinesText(lines: $e->lines),
            ));
        } catch (InventoryReservedFloorException $e) {
            // The service's words name the product, its variant and the location as typed.
            throw RefusedException::conflict(code: 'reserved_floor', sentence: $e->operatorMessage());
        } catch (RuntimeException $e) {
            throw self::refused(e: $e, pointer: $combinationId > 0 ? '/combination_id' : '/item_id', words: $this->writeOffWords(e: $e, itemId: $itemId, combinationId: $combinationId)) ?? $e;
        }

        self::checkAgain();

        return [
            'operation_id' => (string) $result['operation_id'],
            'rows' => (int) $result['rows'],
            'written_off' => (float) $result['written_off'],
            'message' => Text::sprintf('COM_ALFA_INVENTORY_AUDIT_WRITEOFF_DONE', $unit, (string) $result['operation_id'], (int) $result['rows']),
        ];
    }

    /**
     * Record the stock identity one order line's stock moves against when the product or combination it was sold as no
     * longer exists: the product itself (historical_parent), or a combination of the same product, archived ones
     * included (bind_unit, the only action that takes a combination). A correction names the effective resolution it
     * takes the place of (supersedes), the earlier one kept; it is refused once stock moved for the line, or when the
     * named resolution is no longer the effective one. The order line itself is never changed. The order's stock
     * movements refused for want of that identity are queued again and tried here at once; what is not applied stays
     * queued for Apply outstanding stock movements. The check runs again after.
     *
     * @param int $lineId The order line.
     * @param string $action historical_parent or bind_unit.
     * @param int $combinationId The combination to bind to (bind_unit), 0 for the product itself.
     * @param string $reason Why.
     * @param int|null $supersedes The effective resolution a correction takes the place of; null for a first one.
     *
     * @return array{resolution_id: int, operation_id: string, order_id: int, queued: int, applied: int, refused: int, waiting: int, message: string}
     *
     * @throws RefusedException When refused: the request's values 422 at their pointer, the line's state 409.
     *
     * @since  2.3.0
     */
    public function resolveLine(int $lineId, string $action, int $combinationId, string $reason, ?int $supersedes): array
    {
        $reason = self::reason(reason: $reason, required: 'COM_ALFA_INVENTORY_LINE_RESOLVE_REASON_REQUIRED');
        $supersedes = $supersedes !== null && $supersedes > 0 ? $supersedes : null;

        try {
            $result = (new InventoryService())->resolveLine(
                orderItemId: $lineId,
                action: $action,
                resolvedCombinationId: $action === InventoryService::RESOLVE_BIND_UNIT ? $combinationId : 0,
                reason: $reason,
                supersedes: $supersedes,
                context: new InventoryContext(userId: $this->userId),
            );
        } catch (InventoryLineResolutionException $e) {
            [$pointer, $status] = self::LINE_REFUSALS[$e->reason] ?? ['', Refusal::CONFLICT];

            throw new RefusedException(new Refusal(
                code: $e->reason,
                sentence: Text::sprintf('COM_ALFA_INVENTORY_LINE_RESOLVE_REFUSED', $lineId, Text::_('COM_ALFA_INVENTORY_LINE_RESOLVE_REFUSED_' . strtoupper($e->reason))),
                pointer: $pointer,
                status: $status,
            ));
        } catch (RuntimeException $e) {
            throw self::refused(e: $e, pointer: '', words: self::words(e: $e)) ?? $e;
        }

        // The order's refused stock movements, queued again by the resolution, are tried first: the resolution is
        // committed, so nothing read afterwards may keep them from running.
        $drained = self::drain(obligations: $result['rearmed'], what: sprintf('queued again by the resolution of order line #%d', $lineId));
        $queued = \count($result['rearmed']);
        $parent = $action === InventoryService::RESOLVE_HISTORICAL_PARENT;

        // A correction names the stock identity the line now moves against; a first resolution names what it recorded.
        $message = $supersedes !== null
            ? Text::sprintf('COM_ALFA_INVENTORY_LINE_RESOLVE_CORRECTED', $lineId, self::resolvedLabel(parent: $parent, resolutionId: (int) $result['resolution_id'], asUnit: true))
            : Text::sprintf('COM_ALFA_INVENTORY_LINE_RESOLVE_DONE', $lineId, self::resolvedLabel(parent: $parent, resolutionId: (int) $result['resolution_id'], asUnit: false));

        self::checkAgain();

        // Neither applied nor refused here: failed in a way a retry may apply, or taken first by another worker, which
        // settles it. Apply outstanding stock movements retries what is left.
        $waiting = $queued - $drained['applied'] - $drained['refused'];

        if ($queued > 0) {
            $message .= ' ' . Text::sprintf('COM_ALFA_INVENTORY_LINE_RESOLVE_REARMED', $queued, (int) $result['order_id'], $drained['applied'], $drained['refused'], $waiting);
        }

        return [
            'resolution_id' => (int) $result['resolution_id'],
            'operation_id' => (string) $result['operation_id'],
            'order_id' => (int) $result['order_id'],
            'queued' => $queued,
            'applied' => $drained['applied'],
            'refused' => $drained['refused'],
            'waiting' => $waiting,
            'message' => $message,
        ];
    }

    /**
     * Serve one order first on the stock records its open reservations stand on: the audited override of first
     * reserved, first served, recorded with the reason. An order that already comes first everywhere changes nothing
     * and is told so. Nothing moves stock in the override; the order's stock movements still owed are then tried at
     * once, each as an ordinary fulfilment. The check runs again after.
     *
     * @param int $orderId The order.
     * @param string $reason Why.
     *
     * @return array{operation_id: ?string, records: int, ahead_of: list<array{source_type: string, source_id: int}>, owed: int, applied: int, message: string}
     *
     * @throws RefusedException Without a reason (422 at /reason), for an order without an open reservation (409), or
     *                          when another stock change held the same rows at that moment (409, nothing written: try
     *                          again).
     *
     * @since  2.3.0
     */
    public function serveFirst(int $orderId, string $reason): array
    {
        $reason = self::reason(reason: $reason, required: 'COM_ALFA_INVENTORY_AUDIT_PRIORITISE_REASON_REQUIRED');

        try {
            $result = (new InventoryService())->prioritiseReservations(
                sourceType: 'order',
                sourceId: $orderId,
                lineId: null,
                reason: $reason,
                context: new InventoryContext(userId: $this->userId, note: $reason),
            );
        } catch (RuntimeException $e) {
            // The stock was held by another stock change of the same rows, such as the order's own status change: the
            // database ended the override whole, and a retry may succeed.
            if (\in_array(MysqlError::number(error: $e), [1205, 1213], true)) {
                throw RefusedException::conflict(code: 'busy', sentence: Text::sprintf('COM_ALFA_INVENTORY_AUDIT_PRIORITISE_BUSY', $orderId));
            }

            throw self::refused(e: $e, pointer: '', words: Text::sprintf('COM_ALFA_INVENTORY_AUDIT_PRIORITISE_REFUSED', $orderId, self::words(e: $e))) ?? $e;
        }

        $answer = ['operation_id' => $result['operation_id'], 'records' => (int) $result['records'], 'ahead_of' => $result['ahead_of'], 'owed' => 0, 'applied' => 0];

        if ($result['operation_id'] === null) {
            return $answer + ['message' => Text::sprintf('COM_ALFA_INVENTORY_AUDIT_PRIORITISE_NOTHING', $orderId)];
        }

        $message = Text::sprintf(
            'COM_ALFA_INVENTORY_AUDIT_PRIORITISE_DONE',
            $orderId,
            (string) $result['operation_id'],
            (int) $result['records'],
            implode(', ', array_map(
                static fn (array $source): string => $source['source_type'] === 'order'
                    ? Text::sprintf('COM_ALFA_INVENTORY_CLAIM_AHEAD_ORDER', (int) $source['source_id'])
                    : Text::sprintf('COM_ALFA_INVENTORY_CLAIM_AHEAD_SOURCE', (string) $source['source_type'], (int) $source['source_id']),
                $result['ahead_of'],
            )),
        );

        // The order's stock movements still owed, tried now that its reservations come first.
        $owed = [];

        try {
            $owed = self::model()->owedMovements(orderId: $orderId);
        } catch (Throwable $e) {
            Log::add(sprintf('Inventory audit: order #%d was served first, but its owed stock movements could not be read: %s', $orderId, ErrorText::of($e)), Log::WARNING, 'com_alfa.inventory');
        }

        $drained = self::drain(obligations: $owed, what: sprintf('owed by order #%d, served first', $orderId));
        self::checkAgain();

        if ($owed !== []) {
            $message .= ' ' . Text::sprintf('COM_ALFA_INVENTORY_AUDIT_PRIORITISE_OWED', \count($owed), $drained['applied'], \count($owed) - $drained['applied']);
        }

        return ['owed' => \count($owed), 'applied' => $drained['applied'], 'message' => $message] + $answer;
    }

    /**
     * The stock check owed again, due now ({@see StockAuditStore::checkNow()}): after a change made here, so the page
     * the operator returns to follows the check and then shows the result with the change in it; and on Check again. A
     * check that cannot be queued is logged.
     *
     * @return Enqueued|null The job, or null when it could not be queued.
     *
     * @since  2.3.0
     */
    public static function checkAgain(): ?Enqueued
    {
        try {
            return StockAuditStore::checkNow();
        } catch (Throwable $e) {
            Log::add('Stock check: the check could not be queued: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, 'com_alfa');

            return null;
        }
    }

    /**
     * A product's repair, as the inventory service records it.
     *
     * @param int $itemId The product.
     *
     * @return array{operation_id: string, corrected: int, corrections: array, holds_released: int}
     *
     * @since  2.3.0
     */
    private function reconcile(int $itemId): array
    {
        return (new InventoryService())->reconcile(itemId: $itemId, sourceType: self::REPAIR_SOURCE, sourceId: $itemId, context: new InventoryContext(userId: $this->userId));
    }

    /**
     * The reason as the inventory service records it: trimmed, 1 to 255 characters.
     *
     * @param string $reason The reason sent.
     * @param string $required The page's sentence for a reason not given.
     *
     * @throws RefusedException When it is empty or longer (422 at /reason).
     *
     * @since  2.3.0
     */
    private static function reason(string $reason, string $required): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw RefusedException::invalid(code: 'reason_required', sentence: Text::_($required), pointer: '/reason');
        }

        if (mb_strlen($reason) > self::REASON_MAX) {
            throw RefusedException::invalid(code: 'reason_too_long', sentence: Text::sprintf('COM_ALFA_INVENTORY_AUDIT_REASON_TOO_LONG', self::REASON_MAX), pointer: '/reason');
        }

        return $reason;
    }

    /**
     * A refusal of an inventory command as a {@see RefusedException}, or null when what was thrown is not one (a
     * database failure). A product, a combination or a line that does not exist is the request's (422 at the pointer
     * of its id); anything else the command refuses is the shop's state (409).
     *
     * @param RuntimeException $e What the command threw.
     * @param string $pointer Where the request names what it acts on.
     * @param string $words The refusal in the page's words.
     *
     * @since  2.3.0
     */
    private static function refused(RuntimeException $e, string $pointer, string $words): ?RefusedException
    {
        if ($e instanceof InventoryUnitException) {
            $gone = \in_array($e->reason, [InventoryUnitException::ITEM_GONE, InventoryUnitException::COMBINATION_GONE], true) && $pointer !== '';
            $at = $e->reason === InventoryUnitException::ITEM_GONE ? '/item_id' : $pointer;

            return $gone
                ? RefusedException::invalid(code: $e->reason, sentence: $words, pointer: $at)
                : RefusedException::conflict(code: $e->reason, sentence: $words);
        }

        // The inventory service refuses its commands with a RuntimeException of its own words; a failure of a statement
        // is the database's, not a refusal.
        if ($e::class === RuntimeException::class && MysqlError::number(error: $e) === 0) {
            return RefusedException::conflict(code: 'refused', sentence: $words);
        }

        return null;
    }

    /**
     * A refusal of the inventory service in the operator's words: a product that no longer exists as the page says it,
     * any other refusal naming a stock identity in the words the service gives the operator, anything else as the
     * service states it.
     *
     * @param RuntimeException $e The refusal.
     *
     * @since  2.3.0
     */
    private static function words(RuntimeException $e): string
    {
        if ($e instanceof InventoryUnitException && $e->reason === InventoryUnitException::ITEM_GONE) {
            return Text::_('COM_ALFA_INVENTORY_AUDIT_REASON_ITEM_GONE');
        }

        return $e instanceof InventoryUnitException ? $e->operatorMessage() : ErrorText::of($e);
    }

    /**
     * The words of a refused write-off that names no claim and no open order line: a stock identity still offered for
     * sale is told to use the stock editor, naming the identity; any other refusal as {@see self::words()} says it.
     * Whether the identity is still offered for sale is read only to choose the words: the service has refused.
     *
     * @param RuntimeException $e The refusal.
     * @param int $itemId The product.
     * @param int $combinationId The combination, 0 for the product itself.
     *
     * @since  2.3.0
     */
    private function writeOffWords(RuntimeException $e, int $itemId, int $combinationId): string
    {
        if (!$e instanceof InventoryUnitException) {
            try {
                if (self::model()->isCurrentUnit(itemId: $itemId, combinationId: $combinationId)) {
                    return Text::sprintf('COM_ALFA_INVENTORY_AUDIT_WRITEOFF_REFUSED_CURRENT', InventoryUnitException::labelFor(itemId: $itemId, combinationId: $combinationId));
                }
            } catch (Throwable $readFailure) {
                Log::add(sprintf('Inventory audit: a refused write-off of item #%d combination #%d could not be worded: %s', $itemId, $combinationId, ErrorText::of($readFailure)), Log::WARNING, 'com_alfa.inventory');
            }
        }

        return self::words(e: $e);
    }

    /**
     * Try the stock movements named at once, each by itself: how many applied and how many were refused. The drain
     * settles what its effects throw; a failure of the queue itself is logged, and the movement stays queued.
     *
     * @param list<array{source_type: string, source_id: int}> $obligations The movements.
     * @param string $what Why they are tried, for the log.
     *
     * @return array{applied: int, refused: int}
     *
     * @since  2.3.0
     */
    private static function drain(array $obligations, string $what): array
    {
        $applied = 0;
        $refused = 0;

        foreach ($obligations as $obligation) {
            try {
                $drained = InventoryEffectOutbox::drain(limit: 1, onlySourceId: (int) $obligation['source_id'], onlySourceType: (string) $obligation['source_type']);
            } catch (Throwable $e) {
                Log::add(sprintf('Inventory audit: the stock movement of %s #%d, %s, could not be tried: %s', (string) $obligation['source_type'], (int) $obligation['source_id'], $what, ErrorText::of($e)), Log::ERROR, 'com_alfa.inventory');

                continue;
            }

            $applied += (int) $drained['applied'];
            $refused += (int) $drained['refused'];
        }

        return ['applied' => $applied, 'refused' => $refused];
    }

    /**
     * What a recorded resolution chose, in the operator's words: the historical parent identity, or the stock unit the
     * line was bound to as the resolution records it. Asked for the unit, the historical parent identity is named as the
     * product itself as well. Should the unit not be read, the resolution is named by its action, and that is logged.
     *
     * @param bool $parent Whether the action recorded is historical_parent.
     * @param int $resolutionId The recorded resolution.
     * @param bool $asUnit Name the stock unit whatever the action (a correction).
     *
     * @since  2.3.0
     */
    private static function resolvedLabel(bool $parent, int $resolutionId, bool $asUnit): string
    {
        if ($parent && !$asUnit) {
            return Text::_('COM_ALFA_INVENTORY_LINE_RESOLVE_PARENT');
        }

        try {
            $unit = self::model()->getResolvedUnit(resolutionId: $resolutionId);
        } catch (Throwable $e) {
            Log::add(sprintf('Inventory audit: order-line resolution #%d is recorded, but its stock unit could not be read for the message: %s', $resolutionId, ErrorText::of($e)), Log::WARNING, 'com_alfa.inventory');

            return Text::_($parent ? 'COM_ALFA_INVENTORY_LINE_RESOLVE_PARENT' : 'COM_ALFA_INVENTORY_LINE_RESOLVE_BIND');
        }

        return $unit['combination_id'] > 0
            ? Text::sprintf('COM_ALFA_INVENTORY_LINE_UNIT_COMBINATION', $unit['combination_id'], $unit['item_id'])
            : Text::sprintf('COM_ALFA_INVENTORY_LINE_UNIT_ITEM', $unit['item_id']);
    }

    /**
     * The page's model, which reads what the words need.
     *
     * @since  2.3.0
     */
    private static function model(): InventoryauditModel
    {
        return Models::of(Models::create(InventoryauditModel::class, ['ignore_request' => true]), InventoryauditModel::class);
    }
}

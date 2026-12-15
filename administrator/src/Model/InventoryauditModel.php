<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\StaffWords;
use Alfa\Component\Alfa\Administrator\Helper\TransactionState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryAvailabilityService;
use Alfa\Component\Alfa\Administrator\Service\Inventory\InventoryEffectOutbox;
use Alfa\Component\Alfa\Administrator\Service\Inventory\StockAuditStore;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use UnexpectedValueException;

/**
 * The inventory audit page's data: the stored result of the stock check's last complete run and
 * where the check stands, read from its store (StockAuditStore). Nothing is computed here: the
 * check is its job's (StockAuditJob), which audits the whole catalogue a batch at a time, and
 * the page shows what it kept. It never repairs anything; the repairs are separate, explicit
 * actions of InventoryauditController. It also reads back the stock unit an
 * order-line resolution recorded, for the operator's confirmation, tells whether a stock
 * identity is still offered for sale, to word a refused write-off, words the open order
 * lines that keep held stock from being written off, and lists the stock movements an order
 * still owes once it has been served first.
 *
 * @since  2.0.0
 */
class InventoryauditModel extends BaseDatabaseModel
{
    /**
     * Where the stock check stands: its state, the last complete summary, the job running, the failure, the next run.
     *
     * @return array See StockAuditStore::status().
     *
     * @since  3.0.0
     */
    public function getStatus(): array
    {
        return $this->store()->status();
    }

    /**
     * One page of a section's stored findings, as the integrity reader reported them.
     *
     * @param string $section The section: a category of inconsistency or a classification.
     * @param int $start The rows before the page.
     * @param int $limit The page's rows.
     *
     * @return array{rows: list<array>, total: int, start: int, limit: int}
     *
     * @since  3.0.0
     */
    public function getPage(string $section, int $start, int $limit): array
    {
        $page = $this->store()->rows(section: $section, offset: $start, limit: $limit);

        return ['rows' => $page['rows'], 'total' => (int) $page['total'], 'start' => max(0, $start), 'limit' => max(1, $limit)];
    }

    /**
     * @since  3.0.0
     */
    private function store(): StockAuditStore
    {
        return new StockAuditStore(db: TransactionState::driver(db: $this->getDatabase()));
    }

    /**
     * The stock unit a recorded order-line resolution binds its line to, as recorded.
     *
     * @param int $resolutionId The resolution.
     *
     * @return array{item_id: int, combination_id: int} Combination 0 is the product itself.
     *
     * @throws UnexpectedValueException When no such resolution is recorded.
     *
     * @since  2.0.0
     */
    public function getResolvedUnit(int $resolutionId): array
    {
        $db = $this->getDatabase();
        $row = $db->setQuery(
            query: 'SELECT ' . $db->quoteName(name: 'resolved_item_id') . ', ' . $db->quoteName(name: 'resolved_combination_id')
            . ' FROM ' . $db->quoteName(name: '#__alfa_inventory_line_resolutions')
            . ' WHERE ' . $db->quoteName(name: 'id') . ' = ' . $resolutionId,
        )->loadAssoc();

        if ($row === null) {
            throw new UnexpectedValueException(sprintf('Inventory: order-line resolution #%d is not recorded.', $resolutionId));
        }

        return [
            'item_id' => (int) $row['resolved_item_id'],
            'combination_id' => (int) $row['resolved_combination_id'],
        ];
    }

    /**
     * Whether a stock identity is still offered for sale: a combination of the product that is
     * not archived, or a product without such combinations, of a product that is not archived
     * itself. Its stock changes through the stock editor, never through the audited write-off,
     * which the inventory service refuses for it; this read only chooses the words of that
     * refusal. A plain read: the inventory service decides under its own locks.
     *
     * @param int $itemId The product.
     * @param int $combinationId The combination, 0 for the product itself.
     *
     * @return bool False as well when the product or the combination does not exist.
     *
     * @since  2.0.0
     */
    public function isCurrentUnit(int $itemId, int $combinationId): bool
    {
        $db = $this->getDatabase();
        $state = $db->setQuery(
            query: 'SELECT ' . $db->quoteName(name: 'state') . ' FROM ' . $db->quoteName(name: '#__alfa_items')
            . ' WHERE ' . $db->quoteName(name: 'id') . ' = ' . $itemId,
        )->loadResult();

        // Every stock identity of an archived product is kept for order history only.
        if ($state === null || !CombinationState::isCurrent(state: $state)) {
            return false;
        }

        if ($combinationId > 0) {
            $combinationState = $db->setQuery(
                query: 'SELECT ' . $db->quoteName(name: 'state') . ' FROM ' . $db->quoteName(name: '#__alfa_item_combinations')
                . ' WHERE ' . $db->quoteName(name: 'id') . ' = ' . $combinationId
                . ' AND ' . $db->quoteName(name: 'item_id') . ' = ' . $itemId,
            )->loadResult();

            return $combinationState !== null && CombinationState::isCurrent(state: $combinationState);
        }

        // The product itself is sold only while it has no current combination.
        return (int) $db->setQuery(
            query: 'SELECT COUNT(*) FROM ' . $db->quoteName(name: '#__alfa_item_combinations')
            . ' WHERE ' . $db->quoteName(name: 'item_id') . ' = ' . $itemId
            . ' AND ' . CombinationState::currentSql(column: $db->quoteName(name: 'state')),
        )->loadResult() === 0;
    }

    /**
     * The stock movements of an order that are still owed and that a retry may apply: its
     * own and its documents', queued or failed, never one refused for the operator (those
     * wait for a resolution). Read once an order has been served first, so they are tried at
     * once. A plain read: the queue's drain claims each one before it applies it.
     *
     * @param int $orderId The order.
     *
     * @return list<array{source_type: string, source_id: int}> In the order they were queued.
     *
     * @since  2.0.0
     */
    public function owedMovements(int $orderId): array
    {
        $db = $this->getDatabase();

        return array_map(
            callback: static fn (object $row): array => ['source_type' => (string) $row->source_type, 'source_id' => (int) $row->source_id],
            array: $db->setQuery(
                query: 'SELECT ' . $db->quoteName(name: 'source_type') . ', ' . $db->quoteName(name: 'source_id')
                . ' FROM ' . $db->quoteName(name: '#__alfa_inventory_effect_outbox')
                . ' WHERE ' . $db->quoteName(name: 'order_id') . ' = ' . $orderId
                . ' AND ' . $db->quoteName(name: 'status') . ' IN (' . $db->quote(text: InventoryEffectOutbox::STATUS_PENDING) . ', ' . $db->quote(text: InventoryEffectOutbox::STATUS_FAILED) . ')'
                . ' ORDER BY ' . $db->quoteName(name: 'id'),
            )->loadObjectList() ?: [],
        );
    }

    /**
     * Open order lines that still rely on a stock identity, in the operator's words: the order,
     * the line and the quantity it still has to deduct, of the first few, then how many more.
     *
     * @param array $lines Entries {order_id, line_id, ordered, outstanding}, as the inventory
     *                     service lists them when it refuses a write-off and as the audit
     *                     reports them on held stock.
     *
     *
     * @since  2.0.0
     */
    public static function openLinesText(array $lines): string
    {
        return StaffWords::few(array_map(
            static fn (array $line): string => Text::sprintf(
                'COM_ALFA_INVENTORY_AUDIT_OPEN_LINE_ITEM',
                (int) $line['order_id'],
                (int) $line['line_id'],
                InventoryAvailabilityService::formatQuantity(value: (float) $line['outstanding']),
            ),
            $lines,
        ));
    }
}

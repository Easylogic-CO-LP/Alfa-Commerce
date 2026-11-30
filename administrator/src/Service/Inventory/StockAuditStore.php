<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Inventory;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\StockAuditJob;

/**
 * The stored result of the stock check (the inventory audit): what its job last found ({@see StoredResult}), the only
 * thing the stock check page, the dashboard tile and the bell read. Its sections are the integrity reader's categories
 * of inconsistency and its classifications, each finding kept as the reader reports it; the summary holds the units and
 * stock records read, each section's count and the products it names, and the inventory version the check began at.
 *
 * Out of date from the inventory's own journal: every committed stock command writes one operation row, so a result is
 * out of date once an operation was journaled after the version its run began at, from that operation's moment. Stock
 * changes write nothing for it.
 *
 * @since  2.3.0
 */
final class StockAuditStore extends StoredResult
{
    public static function key(): string
    {
        return 'stock_audit';
    }

    public static function handler(): string
    {
        return StockAuditJob::NAME;
    }

    public static function sections(): array
    {
        return [...InventoryIntegrityReader::CATEGORIES, ...InventoryIntegrityReader::CLASSIFICATIONS];
    }

    /**
     * The inconsistencies found, by category: the classifications are information, never something to act on.
     *
     * @param array $summary A stored summary.
     *
     * @return array<string, int>
     *
     * @since  2.3.0
     */
    public static function counts(array $summary): array
    {
        $counts = [];

        foreach (InventoryIntegrityReader::CATEGORIES as $category) {
            $count = (int) ($summary['sections'][$category]['count'] ?? 0);

            if ($count > 0) {
                $counts[$category] = $count;
            }
        }

        return $counts;
    }

    /**
     * The findings in one sentence, each category with its count named as the stock check page names it, as a
     * parameter of a core text: its keys and values, said in the language of whoever reads it
     * (NotificationText::readParameter(), a notice, the job's report). Says nothing for none.
     *
     * @param array<string, int> $counts The categories with findings and their counts (counts()).
     *
     * @since  2.3.0
     */
    public static function sentence(array $counts): array
    {
        return NotificationText::join(
            items: array_map(
                static fn (string $category, int $count): array => NotificationText::key('COM_ALFA_STOCK_AUDIT_COUNT', NotificationText::key('COM_ALFA_INVENTORY_AUDIT_CATEGORY_' . strtoupper($category)), NotificationText::number($count)),
                array_map('strval', array_keys($counts)),
                array_values($counts),
            ),
            separator: ', ',
        );
    }

    /**
     * Out of date by a change marked after the run began, or by the first stock command journaled after the inventory
     * version the run began at: from the earlier of the two moments.
     *
     * @param array $summary The stored summary.
     *
     * @since  2.3.0
     */
    protected function outOfDateSince(array $summary): ?string
    {
        $marked = parent::outOfDateSince(summary: $summary);
        $db = $this->db;
        $operation = $db->setQuery(
            'SELECT ' . $db->quoteName('created') . ' FROM ' . $db->quoteName('#__alfa_inventory_operations')
            . ' WHERE ' . $db->quoteName('id') . ' > ' . (int) ($summary['version'] ?? 0) . ' ORDER BY ' . $db->quoteName('id'),
            0,
            1,
        )->loadRow();
        $journaled = null;

        if (\is_array($operation)) {
            // An operation with no moment counts from the moment the check began.
            $journaled = $operation[0] === null ? (string) $summary['now'] : (string) $operation[0];
        }

        $moments = array_filter([$marked, $journaled], static fn (?string $moment): bool => $moment !== null);

        return $moments === [] ? null : min($moments);
    }
}

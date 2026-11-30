<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Order;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\NotificationText;
use Alfa\Component\Alfa\Administrator\Helper\PostCommit;
use Alfa\Component\Alfa\Administrator\Service\Stats\DashboardFiguresStore;
use Alfa\Component\Alfa\Administrator\Service\Stored\StoredResult;
use Alfa\Component\Alfa\Administrator\Service\Task\Job\ReconciliationJob;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Database\DatabaseDriver;
use Throwable;

/**
 * The stored result of the orders' reconciliation check: the orders the facts call broken (needs reconciliation, the
 * orders that name no currency among them) and the orders holding more than they ask (overpaid), as the check's job
 * last judged them with ReconciliationFacts ({@see StoredResult}). The orders list's two attention filters, the
 * Dashboard tile and the bell read it; the list's rows and the order screen still read each order's own facts live.
 *
 * Nothing here is a second truth of an order: it is a dated reading of which orders were found, said as such where it
 * is shown. A write that can change an order's facts (a payment or a shipment row, a document issued, voided or
 * replaced, an order's lines or coupons) marks it out of date once its transaction has committed, and owes a run a few
 * minutes later, so a burst of changes is judged by one run; the Dashboard's figures, which read the same money, are
 * marked with it.
 *
 * @since  2.3.0
 */
final class ReconciliationStore extends StoredResult
{
    /** The orders the facts call broken, and the orders that name no currency. @since 2.3.0 */
    public const SECTION_NEEDS = 'needs';

    /** The orders holding more than they ask. @since 2.3.0 */
    public const SECTION_OVERPAID = 'overpaid';

    /**
     * The minutes a change waits before the run it owes, so a burst of changes is judged once.
     *
     * @since  2.3.0
     */
    public const CHANGE_MINUTES = 10;

    public static function key(): string
    {
        return 'order_reconciliation';
    }

    public static function handler(): string
    {
        return ReconciliationJob::NAME;
    }

    public static function sections(): array
    {
        return [self::SECTION_NEEDS, self::SECTION_OVERPAID];
    }

    public static function counts(array $summary): array
    {
        $counts = [];

        foreach (self::sections() as $section) {
            $count = (int) ($summary['sections'][$section]['count'] ?? 0);

            if ($count > 0) {
                $counts[$section] = $count;
            }
        }

        return $counts;
    }

    /**
     * The findings in one sentence, "3 orders need reconciliation, 1 order is overpaid", as a parameter of a core
     * text: its keys and values, said in the language of whoever reads it (NotificationText::readParameter(), a
     * notice, the job's report). Says nothing for none.
     *
     * @param array<string, int> $counts The sections with orders and their counts (counts()).
     *
     * @since  2.3.0
     */
    public static function sentence(array $counts): array
    {
        $parts = [];

        foreach ($counts as $section => $count) {
            // The count chooses the words, and is said grouped as the reader's language groups numbers.
            $parts[] = NotificationText::plural('COM_ALFA_RECONCILIATION_COUNT_' . strtoupper((string) $section), (int) $count, NotificationText::number((int) $count));
        }

        return NotificationText::join(items: $parts, separator: ', ');
    }

    /**
     * Every order a section lists, as the check kept them: the ids, ascending.
     *
     * @param string $section SECTION_NEEDS or SECTION_OVERPAID.
     *
     * @return list<int>
     *
     * @since  2.3.0
     */
    public function orderIds(string $section): array
    {
        return array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $this->rows(section: $section)['rows']);
    }

    /**
     * A write that can change an order's facts: the result marked out of date and a run owed a few minutes later, once
     * the transaction it is written in has committed, so the shop's money transactions never hold the mark's row. One
     * write and one ask of the job; logged, never the caller's failure.
     *
     * @param DatabaseDriver|null $db The connection the change is written on; the site's when omitted.
     *
     * @since  2.3.0
     */
    public static function changed(?DatabaseDriver $db = null): void
    {
        $db ??= Factory::getContainer()->get('DatabaseDriver');

        try {
            PostCommit::defer(db: $db, label: 'the reconciliation check owed again', work: static function () use ($db): void {
                try {
                    self::markStale(db: $db);
                    self::owe(minutes: self::CHANGE_MINUTES);
                    // The Dashboard's figures read the same money: out of date with it.
                    DashboardFiguresStore::markStale(db: $db);
                } catch (Throwable $e) {
                    Log::add('Reconciliation check: the change could not be marked: ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
                }
            });
        } catch (Throwable $e) {
            Log::add('Reconciliation check: the change could not be marked: ' . ErrorText::of($e), Log::WARNING, 'com_alfa');
        }
    }
}

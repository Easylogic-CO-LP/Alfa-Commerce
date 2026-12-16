<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 *
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Stats;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\OrderStatusHelper;
use Alfa\Component\Alfa\Administrator\Service\Inventory\CombinationState;
use Alfa\Component\Alfa\Administrator\Service\Order\PaymentLedger;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * The four figures of the Dashboard's row of tiles, each read in one statement: what came in today, what waits for a
 * human, what the shop took today, what is running out. Read by the Dashboard's job (DashboardFiguresJob), which keeps
 * them with the other figures; the tiles read what it kept.
 *
 * @since  3.0.0
 */
final class DashboardFigures
{
    /**
     * Orders created since midnight, in the site's own timezone: a merchant's
     * "today" is the one on their wall, not UTC's.
     *
     *
     * @since  3.0.0
     */
    public static function ordersToday(): int
    {
        $db = self::db();
        $start = Factory::getDate('today midnight', Factory::getApplication()->get('offset', 'UTC'))
            ->toSql();

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('created') . ' >= :start')
                ->where($db->quoteName('state') . ' <> -2')
                ->bind(':start', $start),
        )->loadResult();
    }

    /**
     * Orders still sitting in the initial status: the queue a human works from.
     *
     *
     * @since  3.0.0
     */
    public static function ordersAwaiting(): int
    {
        $initial = (int) OrderStatusHelper::getInitialId();

        if ($initial <= 0) {
            return 0;
        }

        $db = self::db();

        return (int) $db->setQuery(
            $db->getQuery(true)
                ->select('COUNT(*)')
                ->from($db->quoteName('#__alfa_orders'))
                ->where($db->quoteName('id_order_status') . ' = :initial')
                ->where($db->quoteName('state') . ' <> -2')
                ->bind(':initial', $initial, ParameterType::INTEGER),
        )->loadResult();
    }

    /**
     * Settled takings since the merchant's own midnight, in the store's own currency.
     *
     * Refund rows carry their own payment_type, so netting them off is a sum, not
     * a subtraction the caller has to remember.
     *
     * @return array{amount: float, currency: int, others: int} The takings in the shop's currency, that currency, and how
     *                                                          many other currencies also took money today.
     *
     * @since  3.0.0
     */
    public static function takingsToday(): array
    {
        $db = self::db();
        // The merchant's midnight, not UTC's: the same boundary the orders tile uses,
        // so "3 orders today" and "142 € today" can never disagree about when today
        // started.
        $since = Factory::getDate('today midnight', Factory::getApplication()->get('offset', 'UTC'))->toSql();

        // Takings: settled payments, less the chargebacks lost disputes booked, plus their reversals. A
        // payment is money in its ORDER's currency, so the rows are grouped by
        // the currency the order names and only where that currency has a row:
        // the money of an order that names none is in no figure.
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select([$db->quoteName('o.id_currency', 'id_currency'), 'SUM(' . PaymentLedger::takingsAmount('p') . ') AS total'])
                ->from($db->quoteName('#__alfa_order_payments', 'p') . PaymentLedger::reversalTargetJoin('p', 't') . PaymentLedger::orderJoin('p', 'o', 'c'))
                ->where(PaymentLedger::takingsPredicate('p', 't'))
                ->where($db->quoteName('p.processed_at') . ' >= :since')
                ->group($db->quoteName('o.id_currency'))
                ->bind(':since', $since),
        )->loadObjectList('id_currency') ?: [];

        $store = Currency::getDefault();

        return [
            'amount' => (float) ($rows[$store->getId()]->total ?? 0.0),
            'currency' => $store->getId(),
            'others' => \count(array_filter(
                $rows,
                static fn (object $row): bool => (int) $row->id_currency !== $store->getId() && (float) $row->total > 0,
            )),
        ];
    }

    /**
     * Stock units at or below the low-stock mark they asked to be watched at.
     * Combinations answer for themselves; a simple product answers for itself,
     * and a product whose combinations are all archived is a simple product.
     *
     *
     * @since  3.0.0
     */
    public static function lowStockUnits(): int
    {
        $db = self::db();

        // THE SHOP-WIDE THRESHOLD COMPLETES THE CHAIN HERE TOO.
        //
        // This counted only units whose own `stock_low` was positive, so every
        // product left on "Use Global" was invisible to the card: the same
        // gap the low-stock NOTIFICATION had, and the third of the three
        // places this one rule was being resolved. The item form has always
        // resolved it correctly and states the contract: an empty item value
        // means "inherit the shop-wide threshold", not "this product has
        // none".
        //
        // A float from the component configuration, so it is interpolated
        // rather than bound; NULLIF keeps a stored 0 meaning "not set", which
        // is how the combination expression already read it.
        $global = (float) ComponentHelper::getParams('com_alfa')->get('stock_low', 5);
        $itemThreshold = 'COALESCE(NULLIF(i.' . $db->quoteName('stock_low') . ', 0), ' . $global . ')';
        $unitThreshold = 'COALESCE(NULLIF(c.' . $db->quoteName('stock_low') . ', 0), NULLIF(i.'
            . $db->quoteName('stock_low') . ', 0), ' . $global . ')';

        $items = (int) $db->setQuery(
            'SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_items', 'i')
            . ' WHERE i.' . $db->quoteName('state') . ' = 1'
            . ' AND i.' . $db->quoteName('manage_stock') . ' = 1'
            . ' AND ' . $itemThreshold . ' > 0'
            . ' AND i.' . $db->quoteName('available_quantity') . ' <= ' . $itemThreshold
            . ' AND NOT EXISTS (SELECT 1 FROM ' . $db->quoteName('#__alfa_item_combinations', 'c')
            . ' WHERE c.' . $db->quoteName('item_id') . ' = i.' . $db->quoteName('id')
            . ' AND ' . CombinationState::currentSql(column: 'c.' . $db->quoteName('state')) . ')',
        )->loadResult();

        $combinations = (int) $db->setQuery(
            'SELECT COUNT(*) FROM ' . $db->quoteName('#__alfa_item_combinations', 'c')
            . ' JOIN ' . $db->quoteName('#__alfa_items', 'i') . ' ON i.' . $db->quoteName('id') . ' = c.' . $db->quoteName('item_id')
            . ' WHERE c.' . $db->quoteName('state') . ' = 1 AND i.' . $db->quoteName('state') . ' = 1'
            . ' AND ' . $unitThreshold . ' > 0'
            . ' AND c.' . $db->quoteName('available_quantity') . ' <= ' . $unitThreshold,
        )->loadResult();

        return $items + $combinations;
    }

    /**
     * @since  3.0.0
     */
    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Pricing;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * A price comes down to zero, never below: the one judgment of a price change entered on a product, a variant or an
 * option (its price rows, the variants grid, the options, the REST API's units and products). A price or a sale below
 * zero is refused; a decrease by a percentage takes at most 100%; a decrease by an amount takes at most the product's
 * lowest price, the price its own price rows give where none of them is lower (a row's sale where it has one).
 * Discount rules and cart rules keep their own percentage ceiling, and the pricing engine floors every unit at zero
 * for a value that never passed a save.
 *
 * @since  2.3.0
 */
final class PriceFloor
{
    /**
     * A decrease by a percentage above 100.
     *
     * @since  2.3.0
     */
    public const PERCENT = 'percent';

    /**
     * A decrease by an amount above the product's lowest price.
     *
     * @since  2.3.0
     */
    public const AMOUNT = 'amount';

    /**
     * An amount written below zero, which turns the operation the other way.
     *
     * @since  2.3.0
     */
    public const SIGNED = 'signed';

    /**
     * The product's lowest price as its own published price rows state it (a row's sale where it has one), the price a
     * variant's or an option's decrease is taken off; null when it has none.
     *
     * @param int $itemId The product.
     *
     * @since  2.3.0
     */
    public static function lowestOf(int $itemId, ?DatabaseInterface $db = null): ?string
    {
        if ($itemId <= 0) {
            return null;
        }

        $db ??= Factory::getContainer()->get(DatabaseInterface::class);
        $lowest = $db->setQuery(
            'SELECT MIN(COALESCE(' . $db->quoteName('override_value') . ', ' . $db->quoteName('value') . ')) FROM ' . $db->quoteName('#__alfa_items_prices')
            . ' WHERE ' . $db->quoteName('item_id') . ' = ' . $itemId
            . ' AND (' . $db->quoteName('combination_id') . ' IS NULL OR ' . $db->quoteName('combination_id') . ' = 0)'
            . ' AND ' . $db->quoteName('state') . ' = 1 AND ' . $db->quoteName('mode') . " = 'price'",
        )->loadResult();

        return $lowest === null ? null : (string) $lowest;
    }

    /**
     * An amount as a refusal names it: no more decimals than it needs, two at least (100.00000000 is 100.00).
     *
     * @param string $amount The amount as stored.
     *
     * @since  2.3.0
     */
    public static function shown(string $amount): string
    {
        if (!str_contains($amount, '.')) {
            return $amount . '.00';
        }

        [$whole, $fraction] = explode('.', $amount, 2);

        return $whole . '.' . str_pad(rtrim($fraction, '0'), 2, '0');
    }

    /**
     * Whether a price or a sale is below zero.
     *
     * @param mixed $figure The figure as typed; anything that is not a number is judged elsewhere.
     *
     * @since  2.3.0
     */
    public static function belowZero(mixed $figure): bool
    {
        $amount = self::amount($figure);

        return $amount !== null && $amount->isNegative() && !$amount->isZero();
    }

    /**
     * Why a price change is refused, or null when it is allowed: PERCENT for a decrease by a percentage above 100,
     * AMOUNT for a decrease by an amount above the lowest price, SIGNED for an amount written below zero.
     *
     * @param string|null $operation '+', '-', '%' or '-%'.
     * @param mixed $figure The amount or the percentage, as typed.
     * @param string|null $lowest The product's lowest price (lowestOf()); null when it has none, which judges no amount.
     *
     * @since  2.3.0
     */
    public static function changeRefusal(?string $operation, mixed $figure, ?string $lowest): ?string
    {
        $amount = self::amount($figure);

        if ($amount === null || $operation === null || $operation === '') {
            return null;
        }

        if ($amount->isNegative() && !$amount->isZero()) {
            return self::SIGNED;
        }

        if ($operation === '-%' && $amount->compare(ExactAmount::of('100')) > 0) {
            return self::PERCENT;
        }

        if ($operation === '-' && $lowest !== null && ($floor = self::amount($lowest)) !== null && $amount->compare($floor) > 0) {
            return self::AMOUNT;
        }

        return null;
    }

    /**
     * The figure as an exact amount; null for a blank or a figure that is not a number.
     *
     * @since  2.3.0
     */
    private static function amount(mixed $figure): ?ExactAmount
    {
        if (!\is_scalar($figure) || trim((string) $figure) === '' || !is_numeric(trim((string) $figure))) {
            return null;
        }

        try {
            return ExactAmount::ofNumber(trim((string) $figure));
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Pricing;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\AlfapricesField;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceComputationEngine;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceDataLoader;
use InvalidArgumentException;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * A price comes down to zero, never below: the one judgment of a price change entered on a product, a variant or an
 * option (its price rows, the variants grid, the options, the REST API's units and products). A price or a sale below
 * zero is refused; a decrease by a percentage takes at most 100%; a decrease by an amount takes at most the product's
 * lowest price on the base it is taken off: before tax for a change on the net price, with the product's tax for one
 * on the final price (lowestOf()). Discount rules and cart rules keep their own percentage ceiling, and the pricing
 * engine floors every unit at zero for a value that never passed a save.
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
     * The product's lowest price, the price a variant's or an option's decrease is taken off, on both bases: net, before
     * tax, and final, with the tax the product takes where its form shows its final price (the shop's default
     * currency, no place, a guest: AlfapricesField::anyContext()). Each of its active price rows gives its price, or its
     * sale where it has one: a sale on the net price is a net, taxed for the final; a sale on the final price is a final,
     * untaxed for the net. Null when it has no active price row.
     *
     * The rows are the product's stored ones, or the ones a save is writing when it changes them: the item screen's
     * jform[prices], or the REST API's rows, read as the save stores them (ItemModel::setPrices()).
     *
     * @param int $itemId The product.
     * @param array<int, mixed>|null $rows The product's own price rows as the save writes them; null for the stored ones.
     *
     * @return array{net: string, final: string}|null
     *
     * @since  2.3.0
     */
    public static function lowestOf(int $itemId, ?array $rows = null, ?DatabaseInterface $db = null): ?array
    {
        if ($itemId <= 0 && $rows === null) {
            return null;
        }

        if ($rows === null) {
            $db ??= Factory::getContainer()->get(DatabaseInterface::class);
            $rows = $db->setQuery(
                'SELECT ' . implode(', ', $db->quoteName(['value', 'override_value', 'override_type', 'state'])) . ' FROM ' . $db->quoteName('#__alfa_items_prices')
                . ' WHERE ' . $db->quoteName('item_id') . ' = ' . $itemId
                . ' AND (' . $db->quoteName('combination_id') . ' IS NULL OR ' . $db->quoteName('combination_id') . ' = 0)'
                . ' AND ' . $db->quoteName('mode') . " = 'price'",
            )->loadAssocList() ?: [];
        }

        $factor = null;
        $net = null;
        $final = null;

        foreach ($rows as $row) {
            if (!\is_array($row) || ($row['_mode'] ?? $row['mode'] ?? 'price') === 'adjust'
                || (string) ($row['price_status'] ?? $row['state'] ?? '1') !== '1') {
                continue;
            }

            $value = self::amount($row['value'] ?? null) ?? ExactAmount::of('0');
            $sale = self::amount($row['override_value'] ?? null);
            $factor ??= self::taxFactor(itemId: $itemId);

            if ($sale !== null && ($row['override_type'] ?? 'start') === 'final') {
                $rowFinal = (float) $sale->text();
                $rowNet = $rowFinal / $factor;
            } else {
                $rowNet = (float) ($sale ?? $value)->text();
                $rowFinal = $rowNet * $factor;
            }

            $net = $net === null ? $rowNet : min($net, $rowNet);
            $final = $final === null ? $rowFinal : min($final, $rowFinal);
        }

        if ($net === null || $final === null) {
            return null;
        }

        // Eight places, as the price columns hold them: a figure the arithmetic leaves a hair off is the stored one.
        return ['net' => sprintf('%.8F', $net), 'final' => sprintf('%.8F', $final)];
    }

    /**
     * The tax the product takes where its form shows its final price, as the factor its net is multiplied by; 1 when
     * it cannot be read (the final price is then judged as the net is).
     *
     * @param int $itemId The product.
     *
     * @since  2.3.0
     */
    private static function taxFactor(int $itemId): float
    {
        if ($itemId <= 0) {
            return 1.0;
        }

        try {
            $taxes = (new PriceDataLoader())->loadBatch(productIds: [$itemId], context: AlfapricesField::anyContext())->getTaxesFor($itemId);
            $factor = (new PriceComputationEngine())->taxFactor(taxes: $taxes);

            return $factor > 0 ? $factor : 1.0;
        } catch (Throwable) {
            return 1.0;
        }
    }

    /**
     * The lowest price a refusal names: the figure, and the base it is on.
     *
     * @param array{net: string, final: string} $lowest The product's lowest price (lowestOf()).
     * @param string $target start for a change on the net price, final for one on the final price.
     *
     * @since  2.3.0
     */
    public static function shownLowest(array $lowest, string $target): string
    {
        return $target === 'final'
            ? Text::sprintf('COM_ALFA_PRICE_FLOOR_WITH_TAX', self::shown($lowest['final']))
            : Text::sprintf('COM_ALFA_PRICE_FLOOR_BEFORE_TAX', self::shown($lowest['net']));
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
     * AMOUNT for a decrease by an amount above the lowest price on the base it is taken off, SIGNED for an amount
     * written below zero.
     *
     * @param string|null $operation '+', '-', '%' or '-%'.
     * @param mixed $figure The amount or the percentage, as typed.
     * @param array{net: string, final: string}|null $lowest The product's lowest price (lowestOf()); null when it has
     *                                                       none, which judges no amount.
     * @param string $target start for a change on the net price, final for one on the final price.
     *
     * @since  2.3.0
     */
    public static function changeRefusal(?string $operation, mixed $figure, ?array $lowest, string $target = 'start'): ?string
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

        if ($operation === '-' && $lowest !== null && ($floor = self::amount($lowest[$target === 'final' ? 'final' : 'net'] ?? null)) !== null && $amount->compare($floor) > 0) {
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

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Pricing;

defined('_JEXEC') or die;

/**
 * Discount Summary
 *
 * The discounts a line was given: their total and the list of applied rules.
 *
 * Responsibilities:
 * - Track total discount amount
 * - Maintain list of applied discounts
 * - Answer which rules were applied, by type and code
 * @since  1.0.0
 */
class DiscountSummary
{
    private Money $total;
    private array $applied; // Array of AppliedDiscount objects

    public function __construct(Money $total, array $applied = [])
    {
        $this->total = $total;
        $this->applied = $applied;
    }

    // Basic getters

    /**
     * Get total discount amount
     * @since  1.0.0
     */
    public function getTotal(): Money
    {
        return $this->total;
    }

    /**
     * Get all applied discounts
     *
     * @return array Array of AppliedDiscount objects
     * @since  1.0.0
     */
    public function getApplied(): array
    {
        return $this->applied;
    }

    /**
     * Check if any discounts are applied
     * @since  1.0.0
     */
    public function hasDiscounts(): bool
    {
        return $this->total->isPositive();
    }

    /**
     * Get number of applied discounts
     * @since  1.0.0
     */
    public function getCount(): int
    {
        return count($this->applied);
    }

    // NO PERCENTAGE IS WORKED OUT HERE.
    //
    // A saving's percentage, in all and by stage, is measured on the line's
    // exact amounts, which only the result holds: PriceResult::getSavingsPercent()
    // and getSavingsPercentBreakdown(). Measured here, on the money handed in,
    // it was rounded to cents first and a rule of 10% read 9.99.
    //
    // Nor is a rule's own figure added up per stage: two stacked 20% rules take
    // 36%, not 40%, because the second takes its cut from what the first left.
    // A rule's nominal value is on the AppliedDiscount itself ($percent), which
    // is the rule as configured, not a claim about what was saved.

    // Discount querying

    /**
     * Get discounts by type
     *
     * @param string $type 'percentage', 'fixed_amount', etc.
     * @return array Filtered discounts
     * @since  1.0.0
     */
    public function getDiscountsByType(string $type): array
    {
        return array_filter(
            $this->applied,
            fn ($discount) => $discount->type === $type,
        );
    }

    /**
     * Get discount by code
     *
     * @param string $code Discount code
     * @return object|null AppliedDiscount or null if not found
     * @since  1.0.0
     */
    public function getDiscountByCode(string $code): ?object
    {
        foreach ($this->applied as $discount) {
            if (isset($discount->code) && $discount->code === $code) {
                return $discount;
            }
        }

        return null;
    }

    /**
     * Check if a specific discount code was applied
     *
     * @param string $code Discount code
     * @since  1.0.0
     */
    public function hasDiscountCode(string $code): bool
    {
        return $this->getDiscountByCode($code) !== null;
    }

    // Export methods

    /**
     * Export as array for APIs/JSON: the total as money text ({@see PublishedDecimal}).
     * @since  1.0.0
     */
    public function toArray(): array
    {
        return [
            'total' => [
                'amount' => PublishedDecimal::money($this->total),
                'formatted' => $this->total->format(),
            ],
            'count' => $this->getCount(),
            'has_discounts' => $this->hasDiscounts(),
            'applied' => array_map(fn ($d) => $d->toArray(), $this->applied),
        ];
    }
}

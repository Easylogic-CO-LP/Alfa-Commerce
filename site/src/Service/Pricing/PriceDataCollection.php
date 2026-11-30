<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Pricing;

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Pricing\DiscountUnits;

/**
 * The price rows, discount rules and taxes loaded for a batch of products under one pricing context. A discount rule
 * row carries what the rule names of the product (unit_only, unit_except: DiscountUnits): the rules a unit takes are
 * the rows that take in that unit, so a rule naming one variant of a product prices that variant alone, and an
 * exception naming a variant leaves that variant out.
 *
 * @since  1.0.0
 */
class PriceDataCollection
{
    protected $prices = [];
    protected $discounts = [];
    protected $taxes = [];

    /**
     * The discount rules matched to each product by their scope, before the product's own switch: what a variant set
     * to take the rules reads while its product is excluded.
     *
     * @var array<int, object[]>
     *
     * @since  2.3.0
     */
    protected array $ruleDiscounts = [];

    /**
     * The products whose own switch excludes them from every discount rule.
     *
     * @var array<int, true>
     *
     * @since  2.3.0
     */
    protected array $excluded = [];

    /**
     * @param array $prices The price rows by product.
     * @param array $discounts The discount rules by product, after each product's own switch (none for an excluded product).
     * @param array $taxes The taxes by product.
     * @param array|null $ruleDiscounts The rules as their scope matched them, before the switch; the discounts when omitted.
     * @param int[] $excludedItemIds The products whose switch excludes them from every rule.
     */
    public function __construct(array $prices = [], array $discounts = [], array $taxes = [], ?array $ruleDiscounts = null, array $excludedItemIds = [])
    {
        $this->prices = $prices;
        $this->discounts = $discounts;
        $this->taxes = $taxes;
        $this->ruleDiscounts = $ruleDiscounts ?? $discounts;
        $this->excluded = array_fill_keys(array_map('intval', $excludedItemIds), true);
    }

    /**
     * Get the price rows for a product.
     *
     * @param int $productId The product id.
     *
     * @return array The price rows (empty when none loaded).
     * @since  1.0.0
     */
    public function getPricesFor(int $productId): array
    {
        return $this->prices[$productId] ?? [];
    }

    /**
     * The discount rules of the product itself (its unit 0), its own switch applied: not a rule that names only
     * variants of it.
     *
     * @param int $productId The product id.
     *
     * @return array The discount rows (empty when none loaded).
     * @since  1.0.0
     */
    public function getDiscountsFor(int $productId): array
    {
        return self::forUnit(rules: $this->discounts[$productId] ?? [], combinationId: 0);
    }

    /**
     * Get the tax rows for a product.
     *
     * @param int $productId The product id.
     *
     * @return array The tax rows (empty when none loaded).
     * @since  1.0.0
     */
    public function getTaxesFor(int $productId): array
    {
        return $this->taxes[$productId] ?? [];
    }

    /**
     * The discount rules matched to a product by their scope, before its own switch, whatever units of it they name.
     *
     * @since  2.3.0
     */
    public function getRuleDiscountsFor(int $productId): array
    {
        return $this->ruleDiscounts[$productId] ?? [];
    }

    /**
     * Whether a product's own switch lets the discount rules apply to it.
     *
     * @since  2.3.0
     */
    public function rulesApplyFor(int $productId): bool
    {
        return !isset($this->excluded[$productId]);
    }

    /**
     * The discount rules one unit of a product takes by its own switch: 1 the rules as their scope matched them, even
     * while the product is excluded; 0 none; null the product's, its own switch applied (the product itself, or a
     * combination that follows it).
     *
     * Of those, the ones that take in the unit: a rule naming other variants of the product does not, nor one whose
     * exception names this one.
     *
     * @param int $productId The product.
     * @param int|null $switch The unit's own switch.
     * @param int $combinationId The unit: a combination of the product, or 0 for the product itself.
     *
     * @return object[]
     *
     * @since  2.3.0
     */
    public function getUnitDiscountsFor(int $productId, ?int $switch, int $combinationId = 0): array
    {
        return self::forUnit(
            rules: match ($switch) {
                0 => [],
                1 => $this->getRuleDiscountsFor($productId),
                default => $this->discounts[$productId] ?? [],
            },
            combinationId: $combinationId,
        );
    }

    /**
     * The rules that take in one unit (DiscountUnits::reaches()), in their order.
     *
     * @param object[] $rules The rule rows.
     * @param int $combinationId The unit.
     *
     * @return object[]
     *
     * @since  2.3.0
     */
    private static function forUnit(array $rules, int $combinationId): array
    {
        return array_values(array_filter($rules, static fn (object $rule): bool => DiscountUnits::reaches(rule: $rule, combinationId: $combinationId)));
    }

    /**
     * Whether the discount rules apply to one unit of a product by its own switch, as getUnitDiscountsFor() reads it.
     *
     * @param int $productId The product.
     * @param int|null $switch The unit's own switch.
     *
     * @since  2.3.0
     */
    public function rulesApplyForUnit(int $productId, ?int $switch): bool
    {
        return match ($switch) {
            0 => false,
            1 => true,
            default => $this->rulesApplyFor($productId),
        };
    }
}

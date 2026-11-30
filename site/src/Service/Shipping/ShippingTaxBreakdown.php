<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Shipping;

use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;

defined('_JEXEC') or die;

/**
 * The shipping a placed order charges, at each tax rate: what the customer's order
 * view and the order e-mails print under the shipping row.
 *
 * Read from what the parcels froze, never worked out again: a parcel at one rate
 * counts whole at its rate, one split over several rates by its parts
 * (shipping_tax_parts). What the order's shipping rules took off is shared over the
 * rates by their gross with the one allocation (Money::allocateByRatios()), and each
 * rate gives up its net in proportion to its own net over its gross (ShippingPool),
 * as a shipping rule reduces a charge. Documents state their own lines; this is the
 * order's view of the same money.
 *
 * @since  2.3.0
 */
final class ShippingTaxBreakdown
{
    /**
     * The order's shipping at each rate it is charged at, after its shipping rules.
     *
     * @param object[] $parcels The order's live parcels, each with shipping_cost_tax_incl, shipping_cost_tax_excl,
     *                          shipping_tax_rate and shipping_tax_parts as stored.
     * @param Money $charged The shipping the order charges after its shipping rules, tax included, in its money.
     *
     * @return array<int, array{rate: string, net: Money, tax: Money}> One entry a rate with something charged at it,
     *                                                                 lowest rate first.
     *
     * @since  2.3.0
     */
    public static function charged(array $parcels, Money $charged): array
    {
        $currency = $charged->getCurrency();
        $byRate = [];

        foreach ($parcels as $parcel) {
            $parts = ShippingTaxPart::listOf(value: (string) ($parcel->shipping_tax_parts ?? '[]'), currency: $currency) ?? [];
            $pieces = $parts === []
                ? [[
                    ShippingTaxPart::rateText(value: (string) ($parcel->shipping_tax_rate ?? '0')) ?? '0',
                    Money::of((string) ($parcel->shipping_cost_tax_incl ?? '0'), $currency),
                    Money::of((string) ($parcel->shipping_cost_tax_excl ?? '0'), $currency),
                ]]
                : array_map(static fn (ShippingTaxPart $part): array => [$part->rate, $part->gross(), $part->net], $parts);

            foreach ($pieces as [$rate, $gross, $net]) {
                $byRate[$rate] = [
                    ($byRate[$rate][0] ?? Money::zero($currency))->add($gross),
                    ($byRate[$rate][1] ?? Money::zero($currency))->add($net),
                ];
            }
        }

        uksort($byRate, static fn (string|int $a, string|int $b): int => ExactAmount::of((string) $a)->compare(ExactAmount::of((string) $b)));

        $carried = Money::zero($currency);

        foreach ($byRate as [$gross]) {
            $carried = $carried->add($gross);
        }

        // What the shipping rules took: the parcels' charge above what the order charges for shipping.
        $taken = Money::min(Money::max($carried->subtract($charged), Money::zero($currency)), $carried);
        $rows = [];
        $shares = $taken->isPositive()
            ? $taken->allocateByRatios(array_map(static fn (array $pair): int => $pair[0]->getMinorUnits(), array_values($byRate)))
            : [];

        foreach (array_keys($byRate) as $position => $rate) {
            [$gross, $net] = $byRate[$rate];

            if (isset($shares[$position]) && $shares[$position]->isPositive()) {
                $net = $net->subtract((new ShippingPool(gross: $gross, net: $net))->netTaken($shares[$position]));
                $gross = $gross->subtract($shares[$position]);
            }

            if ($gross->isPositive()) {
                $rows[] = ['rate' => (string) $rate, 'net' => $net, 'tax' => $gross->subtract($net)];
            }
        }

        return $rows;
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Shipping;

use Alfa\Component\Alfa\Site\Service\Pricing\AppliedTax;
use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceComputationEngine;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
use Alfa\Component\Alfa\Site\Service\Pricing\StoredDecimal;
use Alfa\Component\Alfa\Site\Service\Pricing\TaxChain;
use InvalidArgumentException;

defined('_JEXEC') or die;

/**
 * THE ONE CALCULATION OF A SHIPPING CHARGE'S TAX, under the method's Shipping tax.
 *
 * Every path that prices or checks a shipping charge comes here: the cart and the
 * checkout, the order builder, the method list's prices, the parcel a placement
 * records, and the charge staff or a REST client enter on an order (ShipmentLedger).
 * Each hands the price as entered, what it means (the entry mode), the method's mode,
 * its own rates for the destination (Fixed) and the goods the charge carries; nothing
 * else computes shipping tax.
 *
 * Fixed: the price through the method's chain (ShippingCharge::fromEntered()), as
 * every shipping charge was taxed before the setting existed.
 *
 * Highest: the price at the highest rate of the goods, as one chain.
 *
 * Proportional: the goods are grouped by their rate, each group's value its lines'
 * net after their own discounts. A group with no value takes no part. Goods at one
 * rate tax the whole charge at it. Goods at several rates split it, so that the part
 * at each rate is in proportion to the goods' value there:
 *
 *  - tax excluded (the price is the net): the net is shared out by the groups' values
 *    with the one allocation (Money::allocateByRatios(), cumulative, each cumulative
 *    figure rounded once, half away from zero, so the parts add up to the net
 *    exactly), and each part's tax is charged on its net at its rate, rounded once,
 *    as a line's tax is (TaxChain::chargeForward());
 *  - tax included (the price is the gross): the gross is shared out by each group's
 *    value times its factor (1 + rate / 100), the weights that make the parts' nets
 *    proportional to the values before any rounding; each part's net is its gross
 *    divided back at its rate, rounded once, and its tax the rest, as a gross at one
 *    rate is split (TaxChain::netOf()). The customer pays exactly the price.
 *
 * Example: product A of 10.00 net at 6% and product B of 50.00 net at 24%, shipping 5.00
 * entered tax excluded: 0.83 at 6% (tax 0.05) and 4.17 at 24% (tax 1.00), 6.05 in
 * all; the exact parts are 0.8333 and 4.1667.
 *
 * Goods at 0% take their part untaxed. Goods that all cost nothing give no value to
 * split by: the charge is taxed at the highest of their rates. With no goods, or only
 * untaxed ones, the charge is untaxed under Proportional and Highest.
 *
 * @since  3.0.0
 */
final class ShippingTaxSplit
{
    /**
     * The charge a price makes under a method's Shipping tax.
     *
     * @param Money $entered The price as entered: the gross with tax included, the net with tax excluded.
     * @param ShippingPriceEntryMode $entry What the price means.
     * @param ShippingTaxMode $mode How the method decides its tax.
     * @param AppliedTax[] $chain The method's own rates for this shipment, in the order they apply (read for Fixed only).
     * @param array<int, array{rate: string|int|float, name: string, net: Money}> $goods The goods the charge carries,
     *                                                                                   one entry a line (shipped
     *                                                                                   goods only): its rate in
     *                                                                                   percent, the name of its tax
     *                                                                                   rule, its net after its own
     *                                                                                   discounts (read for Proportional
     *                                                                                   and Highest only).
     *
     * @throws InvalidArgumentException When the price is negative, a line is not one, or a figure is larger than a split holds.
     *
     * @since  3.0.0
     */
    public static function charge(Money $entered, ShippingPriceEntryMode $entry, ShippingTaxMode $mode, array $chain, array $goods): ShippingCharge
    {
        if ($mode === ShippingTaxMode::Fixed) {
            return ShippingCharge::fromEntered(
                entered: $entered,
                mode:    $entry,
                chain:   $chain,
                rate:    PriceComputationEngine::chainRate(appliedTaxes: $chain),
            );
        }

        $groups = self::groups(goods: $goods, currency: $entered->getCurrency());

        if ($mode === ShippingTaxMode::Highest) {
            return self::atRate(entered: $entered, entry: $entry, group: self::highest(groups: $groups), mode: $mode);
        }

        $valued = array_values(array_filter($groups, static fn (array $group): bool => $group['net']->isPositive()));

        return match (\count($valued)) {
            0 => self::atRate(entered: $entered, entry: $entry, group: self::highest(groups: $groups), mode: $mode),
            1 => self::atRate(entered: $entered, entry: $entry, group: $valued[0], mode: $mode),
            default => self::split(entered: $entered, entry: $entry, groups: $valued),
        };
    }

    /**
     * A changed price of a charge already split, split again as it was: by the goods'
     * value at each rate the parts were frozen with, never by the goods as they stand.
     *
     * @param Money $entered The new price: the gross with tax included, the net with tax excluded.
     * @param ShippingPriceEntryMode $entry What the price means.
     * @param ShippingTaxPart[] $parts The parts frozen with the charge, two or more.
     *
     * @throws InvalidArgumentException When the price is negative or the parts are fewer than two.
     *
     * @since  3.0.0
     */
    public static function again(Money $entered, ShippingPriceEntryMode $entry, array $parts): ShippingCharge
    {
        if (\count($parts) < 2) {
            throw new InvalidArgumentException('A shipping charge is split again over the two rates or more it was split over.');
        }

        return self::split(
            entered: $entered,
            entry:   $entry,
            groups:  array_map(
                static fn (ShippingTaxPart $part): array => ['rate' => $part->rate, 'name' => $part->name, 'net' => $part->itemsNet],
                array_values($parts),
            ),
        );
    }

    /**
     * The rate of a charge split over several rates: the parts' rates weighted by the
     * goods' value each part was split by, rounded once at the third place, half away
     * from zero, as the rate column holds it ('21.000' for goods of 10.00 at 6% and
     * 50.00 at 24%). The rate the parts pay together before their roundings; never a
     * figure money is computed with.
     *
     * @param ShippingTaxPart[] $parts The parts.
     *
     * @throws InvalidArgumentException When there are no parts or their goods' value is larger than a rate holds.
     *
     * @since  3.0.0
     */
    public static function rateOf(array $parts): string
    {
        $weighted = ExactAmount::of('0');
        $whole = 0;

        foreach ($parts as $part) {
            $value = $part->itemsNet->getMinorUnits();
            $whole += $value;
            $weighted = $weighted->plus(ExactAmount::of((string) $value)->timesCount(count: self::thousandths(rate: $part->rate), places: 3));
        }

        if (!\is_int($whole) || $whole <= 0) {
            throw new InvalidArgumentException('A split shipping charge is weighted by goods worth more than nothing.');
        }

        return (string) StoredDecimal::of($weighted->dividedBy(whole: $whole, places: 3), precision: 10, scale: 3);
    }

    /**
     * The charge at one rate, or untaxed: the price through a chain of that one rate.
     *
     * @param Money $entered The price.
     * @param ShippingPriceEntryMode $entry What it means.
     * @param array{rate: string, name: string, net: Money}|null $group The goods at the rate; null for none.
     * @param ShippingTaxMode $mode How the rate was decided.
     *
     * @since  3.0.0
     */
    private static function atRate(Money $entered, ShippingPriceEntryMode $entry, ?array $group, ShippingTaxMode $mode): ShippingCharge
    {
        $chain = $group !== null && ExactAmount::of($group['rate'])->isPositive()
            ? [new AppliedTax(id: 0, name: $group['name'], rate: (float) $group['rate'], jurisdiction: 'national')]
            : [];

        return ShippingCharge::fromEntered(
            entered: $entered,
            mode:    $entry,
            chain:   $chain,
            rate:    PriceComputationEngine::chainRate(appliedTaxes: $chain),
            taxMode: $mode,
        );
    }

    /**
     * The charge split over the goods' rates, by their value (see the class).
     *
     * @param Money $entered The price.
     * @param ShippingPriceEntryMode $entry What it means.
     * @param array<int, array{rate: string, name: string, net: Money}> $groups Two groups or more, each worth more than nothing.
     *
     * @throws InvalidArgumentException When the price is negative or a weight is larger than a split holds.
     *
     * @since  3.0.0
     */
    private static function split(Money $entered, ShippingPriceEntryMode $entry, array $groups): ShippingCharge
    {
        if ($entered->isNegative()) {
            throw new InvalidArgumentException('A carrier quoted a negative price: ' . $entered->getAmount() . '.');
        }

        $currency = $entered->getCurrency();
        $values = array_map(static fn (array $group): int => $group['net']->getMinorUnits(), $groups);
        $parts = [];

        if ($entry === ShippingPriceEntryMode::TaxExcluded) {
            foreach ($entered->allocateByRatios($values) as $index => $net) {
                [, $tax] = TaxChain::chargeForward(net: $net, appliedTaxes: self::applied(group: $groups[$index]));
                $parts[] = new ShippingTaxPart(rate: $groups[$index]['rate'], name: $groups[$index]['name'], itemsNet: $groups[$index]['net'], net: $net, tax: $tax);
            }
        } else {
            // Each value times 1 + rate / 100, in thousandths of a percent: whole numbers, the common factor left out.
            $weights = [];

            foreach ($groups as $index => $group) {
                $weight = $values[$index] * (100000 + self::thousandths(rate: $group['rate']));

                if (!\is_int($weight)) {
                    throw new InvalidArgumentException('The goods are worth more than a shipping charge can be split by.');
                }

                $weights[] = $weight;
            }

            foreach ($entered->allocateByRatios($weights) as $index => $gross) {
                $net = TaxChain::netOf(gross: $gross, rates: [(float) $groups[$index]['rate']]);
                $parts[] = new ShippingTaxPart(rate: $groups[$index]['rate'], name: $groups[$index]['name'], itemsNet: $groups[$index]['net'], net: $net, tax: $gross->subtract($net));
            }
        }

        $net = Money::zero($currency);
        $tax = Money::zero($currency);

        foreach ($parts as $part) {
            $net = $net->add($part->net);
            $tax = $tax->add($part->tax);
        }

        return ShippingCharge::split(
            taxExcl: $net,
            tax:     $tax,
            taxIncl: $net->add($tax),
            taxRate: (float) self::rateOf(parts: $parts),
            mode:    $entry,
            parts:   $parts,
        );
    }

    /**
     * The goods by their rate: one group a rate, its value the lines' nets added up and
     * its name the first one a line at that rate names, in rate order, lowest first.
     *
     * @param array<int, array{rate: string|int|float, name: string, net: Money}> $goods The lines.
     * @param Currency $currency The charge's money.
     *
     * @return array<int, array{rate: string, name: string, net: Money}>
     *
     * @throws InvalidArgumentException When a line's rate is not one, or its net is below zero or in another currency.
     *
     * @since  3.0.0
     */
    private static function groups(array $goods, Currency $currency): array
    {
        $byRate = [];

        foreach ($goods as $line) {
            $rate = ShippingTaxPart::rateText(value: $line['rate'] ?? '') ?? throw new InvalidArgumentException(sprintf(
                'A line taxed at %s is not one a shipping charge can follow.',
                var_export($line['rate'] ?? null, true),
            ));
            $net = $line['net'] ?? null;

            if (!$net instanceof Money || !$net->getCurrency()->equals($currency) || $net->isNegative()) {
                throw new InvalidArgumentException('A line a shipping charge follows states its net, of zero or more, in the charge\'s money.');
            }

            $group = $byRate[$rate] ?? ['rate' => $rate, 'name' => '', 'net' => Money::zero($currency)];
            $group['net'] = $group['net']->add($net);

            if ($group['name'] === '') {
                $group['name'] = (string) ($line['name'] ?? '');
            }

            $byRate[$rate] = $group;
        }

        $groups = array_values($byRate);
        usort($groups, static fn (array $a, array $b): int => ExactAmount::of($a['rate'])->compare(ExactAmount::of($b['rate'])));

        return $groups;
    }

    /**
     * The group at the highest rate; null for no goods.
     *
     * @param array<int, array{rate: string, name: string, net: Money}> $groups In rate order, lowest first.
     *
     * @since  3.0.0
     */
    private static function highest(array $groups): ?array
    {
        return $groups === [] ? null : $groups[array_key_last($groups)];
    }

    /**
     * A group's rate as the tax calculation is handed it: a chain of that one rate.
     *
     * @param array{rate: string, name: string, net: Money} $group The group.
     *
     * @return AppliedTax[]
     *
     * @since  3.0.0
     */
    private static function applied(array $group): array
    {
        return [new AppliedTax(id: 0, name: $group['name'], rate: (float) $group['rate'], jurisdiction: 'national')];
    }

    /**
     * A rate of at most three places as its whole count of thousandths of a percent: '24' is 24000, '6.5' is 6500.
     *
     * @param string $rate The rate's exact decimal text.
     *
     * @since  3.0.0
     */
    private static function thousandths(string $rate): int
    {
        return PublishedDecimal::minorUnits(value: $rate, scale: 3)
            ?? throw new InvalidArgumentException(sprintf("A shipping tax rate has at most three places, not '%s'.", $rate));
    }
}

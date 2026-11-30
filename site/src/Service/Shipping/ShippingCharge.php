<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Shipping;

use Alfa\Component\Alfa\Site\Service\Pricing\AppliedTax;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\TaxChain;
use InvalidArgumentException;

defined('_JEXEC') or die;

/**
 * A shipping charge in canonical form: net, tax and gross in one currency,
 * with the rate the tax was charged at, the ordered rates it was calculated
 * with and the name of the tax rule behind each, how the figures were formed,
 * how the tax was decided (the method's Shipping tax) and, for a charge split
 * over several rates, its parts.
 *
 * THE ONLY SHAPE SHIPPING MONEY TAKES AFTER A CARRIER ANSWERS. The cart, the
 * order, discounts, documents, credits and refunds read these amounts; none
 * of them re-reads what the merchant entered, the entry mode or the tax rules.
 *
 * The net plus the tax is the gross to the minor unit, neither is ever below
 * zero, and a charge that carries tax names the rate it was taxed at: a rate
 * cannot be recovered from rounded amounts (8.06 net of 10.00 reads as
 * 24.069%), so it travels with them and is frozen with them.
 *
 * A charge split over several rates (Proportional, goods at more than one rate)
 * holds its parts: their nets add up to the net and their taxes to the tax, it
 * names no chain, and its rate is the parts' rates weighted by the goods' value
 * each part was split by ({@see ShippingTaxSplit::rateOf()}), for display and
 * reconciliation only: the parts are what is charged at each rate.
 *
 * @since  2.0.0
 */
final class ShippingCharge
{
    /**
     * @param Money $taxExcl The net charge.
     * @param Money $tax The tax on it.
     * @param Money $taxIncl The gross charge.
     * @param float $taxRate The rate the tax was charged at, in percent, at three places: the chain's
     *                       combined rate, for display, reporting and reconciliation.
     * @param ShippingChargeBasis $basis How the figures were formed: under an entry mode, or as a carrier stated them.
     * @param array<int, array{rate: string, name: string}> $chain The rates the charge was calculated with, in the
     *                                                             order they apply, each as its exact decimal text with
     *                                                             the name of the tax rule that applied it ('' when no
     *                                                             rule did); empty for an untaxed charge and for a
     *                                                             charge split over several rates.
     * @param ShippingTaxMode $mode How the tax was decided: the method's own rules, or the goods it carries.
     * @param ShippingTaxPart[] $parts The charge at each rate, when it is split over several; empty otherwise.
     *
     * @throws InvalidArgumentException When the three amounts are not one canonical charge, or the parts are not its parts.
     *
     * @since  2.0.0
     */
    private function __construct(
        public readonly Money $taxExcl,
        public readonly Money $tax,
        public readonly Money $taxIncl,
        public readonly float $taxRate,
        public readonly ShippingChargeBasis $basis,
        public readonly array $chain,
        public readonly ShippingTaxMode $mode = ShippingTaxMode::Fixed,
        public readonly array $parts = [],
    ) {
        $currency = $taxIncl->getCurrency();

        if (!$taxExcl->getCurrency()->equals($currency) || !$tax->getCurrency()->equals($currency)) {
            throw new InvalidArgumentException('A shipping charge is stated in one currency.');
        }

        if ($taxExcl->isNegative() || $tax->isNegative()) {
            throw new InvalidArgumentException('A shipping charge and its tax are never below zero.');
        }

        if (!$taxExcl->add($tax)->equals($taxIncl)) {
            throw new InvalidArgumentException(sprintf(
                'A shipping charge\'s net %s and tax %s must make its gross %s exactly.',
                $taxExcl->getAmount(),
                $tax->getAmount(),
                $taxIncl->getAmount(),
            ));
        }

        if (!is_finite($taxRate) || $taxRate < 0.0 || $taxRate > 9999999.999) {
            throw new InvalidArgumentException('A shipping tax rate is a percentage of zero or more.');
        }

        if ($tax->isPositive() && $taxRate <= 0.0) {
            throw new InvalidArgumentException('A shipping charge that carries tax names the rate it was taxed at.');
        }

        if ($parts !== []) {
            self::assertParts(taxExcl: $taxExcl, tax: $tax, chain: $chain, mode: $mode, parts: $parts);
        }
    }

    /**
     * Refuse parts that are not this charge's: two or more, at rates told apart, a
     * Proportional charge that names no chain, their nets adding up to the net and
     * their taxes to the tax.
     *
     * @param Money $taxExcl The charge's net.
     * @param Money $tax Its tax.
     * @param array $chain Its chain.
     * @param ShippingTaxMode $mode How its tax was decided.
     * @param array $parts The parts.
     *
     * @throws InvalidArgumentException When they are not.
     *
     * @since  2.3.0
     */
    private static function assertParts(Money $taxExcl, Money $tax, array $chain, ShippingTaxMode $mode, array $parts): void
    {
        if ($mode !== ShippingTaxMode::Proportional || $chain !== [] || !array_is_list($parts) || \count($parts) < 2) {
            throw new InvalidArgumentException('A shipping charge is split over two rates or more, Proportional, with no chain of its own.');
        }

        $net = Money::zero($taxExcl->getCurrency());
        $taxed = Money::zero($taxExcl->getCurrency());
        $rates = [];

        foreach ($parts as $part) {
            if (!$part instanceof ShippingTaxPart || isset($rates[$part->rate]) || !$part->net->getCurrency()->equals($taxExcl->getCurrency())) {
                throw new InvalidArgumentException('A shipping charge\'s parts are each at a rate of their own, in its currency.');
            }

            $rates[$part->rate] = true;
            $net = $net->add($part->net);
            $taxed = $taxed->add($part->tax);
        }

        if (!$net->equals($taxExcl) || !$taxed->equals($tax)) {
            throw new InvalidArgumentException(sprintf(
                'A shipping charge\'s parts add up to its net %s and its tax %s, not %s and %s.',
                $taxExcl->getAmount(),
                $tax->getAmount(),
                $net->getAmount(),
                $taxed->getAmount(),
            ));
        }
    }

    /**
     * A price as the merchant entered it, read through the entry mode and taxed
     * with the chain that applies to the shipment.
     *
     * Tax included: the entered figure is the gross; the net is the gross
     * divided by the chain's exact factor and rounded once, and the tax is what
     * remains, so the customer pays exactly the entered price. Tax excluded:
     * the entered figure is the net; each rate charges once, rounded, on the
     * exact running amount, and the gross is the net and those charges.
     *
     * @param Money $entered The price the carrier quoted, as configured.
     * @param ShippingPriceEntryMode $mode What that price means.
     * @param AppliedTax[] $chain The rates that apply, in order; empty = untaxed.
     * @param float $rate The chain's effective rate, in percent.
     * @param ShippingTaxMode $taxMode How the chain was decided: the method's own rules (fixed), or the goods it
     *                                 carries when they all stand at one rate.
     *
     * @throws InvalidArgumentException When the price is negative or the chain cannot carry it.
     *
     * @since  2.0.0
     */
    public static function fromEntered(Money $entered, ShippingPriceEntryMode $mode, array $chain, float $rate, ShippingTaxMode $taxMode = ShippingTaxMode::Fixed): self
    {
        if ($entered->isNegative()) {
            throw new InvalidArgumentException('A carrier quoted a negative price: ' . $entered->getAmount() . '.');
        }

        $basis = ShippingChargeBasis::ofMode($mode);

        if ($chain === []) {
            return new self($entered, Money::zero($entered->getCurrency()), $entered, 0.0, $basis, [], $taxMode);
        }

        $rates = array_map(
            static fn (AppliedTax $tax): array => ['rate' => ExactAmount::ofNumber($tax->rate)->text(), 'name' => $tax->name],
            array_values($chain),
        );

        if ($mode === ShippingPriceEntryMode::TaxIncluded) {
            $net = TaxChain::netOf(gross: $entered, rates: array_map(static fn (AppliedTax $tax): float => $tax->rate, $chain));

            return new self($net, $entered->subtract($net), $entered, round($rate, 3), $basis, $rates, $taxMode);
        }

        [$gross, $tax] = TaxChain::chargeForward(net: $entered, appliedTaxes: $chain);

        return new self($entered, $tax, $gross, round($rate, 3), $basis, $rates, $taxMode);
    }

    /**
     * A charge split over several rates, as ShippingTaxSplit worked it out: its net,
     * tax and gross are its parts' sums, it names no chain, and its rate is the parts'
     * weighted rate.
     *
     * @param Money $taxExcl The net: the parts' nets.
     * @param Money $tax The tax: the parts' taxes.
     * @param Money $taxIncl The gross.
     * @param float $taxRate The parts' weighted rate, in percent, at three places.
     * @param ShippingPriceEntryMode $mode What the entered price meant.
     * @param ShippingTaxPart[] $parts The charge at each rate, two or more.
     *
     * @throws InvalidArgumentException When the figures are not one canonical charge made of those parts.
     *
     * @since  2.3.0
     */
    public static function split(Money $taxExcl, Money $tax, Money $taxIncl, float $taxRate, ShippingPriceEntryMode $mode, array $parts): self
    {
        return new self($taxExcl, $tax, $taxIncl, round($taxRate, 3), ShippingChargeBasis::ofMode($mode), [], ShippingTaxMode::Proportional, array_values($parts));
    }

    /**
     * Amounts a carrier stated itself.
     *
     * Authoritative: no entry mode and no tax resolution is applied. They are
     * refused unless they are one canonical charge. The one rate the carrier
     * states is the whole of what Alfa knows of how it taxed them, so it is
     * the charge's chain, with no rule's name.
     *
     * @param Money $taxExcl The net charge.
     * @param Money $tax The tax on it.
     * @param Money $taxIncl The gross charge.
     * @param float $taxRate The rate the tax was charged at, in percent.
     *
     * @throws InvalidArgumentException When the amounts are not one canonical charge.
     *
     * @since  2.0.0
     */
    public static function explicit(Money $taxExcl, Money $tax, Money $taxIncl, float $taxRate): self
    {
        $rate = round($taxRate, 3);

        return new self($taxExcl, $tax, $taxIncl, $rate, ShippingChargeBasis::CarrierStated, $rate > 0.0 ? [['rate' => ExactAmount::ofNumber($rate)->text(), 'name' => '']] : []);
    }
}

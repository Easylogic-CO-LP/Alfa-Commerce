<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Shipping;

use Alfa\Component\Alfa\Site\Service\Pricing\Currency;
use Alfa\Component\Alfa\Site\Service\Pricing\ExactAmount;
use Alfa\Component\Alfa\Site\Service\Pricing\Money;
use Alfa\Component\Alfa\Site\Service\Pricing\PublishedDecimal;
use InvalidArgumentException;

defined('_JEXEC') or die;

/**
 * One part of a shipping charge split over several tax rates: the part taxed at one
 * rate, with the goods' value at that rate the charge was split by.
 *
 * A charge taxed Proportional over goods at more than one rate is held as its parts
 * (ShippingCharge::$parts), and a parcel freezes them with its amounts
 * (#__alfa_order_shipments.shipping_tax_parts): the nets add up to the parcel's net,
 * the taxes to its tax. Documents print the shipping one line per part, so the VAT
 * summary of each rate carries its part. A charge taxed at one rate has no parts: its
 * chain and rate say everything.
 *
 * Stored and published as a JSON list, each entry
 * {"rate": "6", "name": "VAT 6%", "items_net": "10.00", "net": "0.83", "tax": "0.05"}:
 * the rate as its exact decimal text, the money at the order currency's scale.
 *
 * @since  2.3.0
 */
final class ShippingTaxPart
{
    /**
     * The keys of a stored part, in the order they are written.
     *
     * @var string[]
     *
     * @since  2.3.0
     */
    private const KEYS = ['rate', 'name', 'items_net', 'net', 'tax'];

    /**
     * @param string $rate The rate, in percent, as its exact decimal text of at most three places ('24', '6', '0').
     * @param string $name The name of the tax rule the goods at this rate carry; '' when they name none.
     * @param Money $itemsNet The goods' net at this rate the charge was split by, above zero.
     * @param Money $net The part of the charge's net taxed at this rate.
     * @param Money $tax The tax on it.
     *
     * @throws InvalidArgumentException When the rate is not one, a figure is below zero, or the money is in two currencies.
     *
     * @since  2.3.0
     */
    public function __construct(
        public readonly string $rate,
        public readonly string $name,
        public readonly Money $itemsNet,
        public readonly Money $net,
        public readonly Money $tax,
    ) {
        if (self::rateText(value: $rate) !== $rate) {
            throw new InvalidArgumentException(sprintf("A shipping tax part's rate is a percentage of zero or more with at most three places, written plain, not '%s'.", $rate));
        }

        $currency = $net->getCurrency();

        if (!$itemsNet->getCurrency()->equals($currency) || !$tax->getCurrency()->equals($currency)) {
            throw new InvalidArgumentException('A shipping tax part is stated in one currency.');
        }

        if (!$itemsNet->isPositive()) {
            throw new InvalidArgumentException('A shipping tax part is split by goods worth more than nothing.');
        }

        if ($net->isNegative() || $tax->isNegative()) {
            throw new InvalidArgumentException('A shipping tax part and its tax are never below zero.');
        }

        if (!ExactAmount::of($rate)->isPositive() && !$tax->isZero()) {
            throw new InvalidArgumentException('A shipping tax part at 0% carries no tax.');
        }
    }

    /**
     * The part's gross: its net and its tax.
     *
     * @since  2.3.0
     */
    public function gross(): Money
    {
        return $this->net->add($this->tax);
    }

    /**
     * The part as the parcel's column and the REST resource hold it: the rate as its
     * exact decimal text, the money at the currency's scale.
     *
     * @return array{rate: string, name: string, items_net: string, net: string, tax: string}
     *
     * @since  2.3.0
     */
    public function toArray(): array
    {
        return [
            'rate' => $this->rate,
            'name' => $this->name,
            'items_net' => PublishedDecimal::money($this->itemsNet),
            'net' => PublishedDecimal::money($this->net),
            'tax' => PublishedDecimal::money($this->tax),
        ];
    }

    /**
     * Parts as the parcel's column holds them: a JSON list of their entries, each name
     * whole and in its own letters.
     *
     * @param ShippingTaxPart[] $parts The parts, in order; empty for a charge at one rate.
     *
     * @since  2.3.0
     */
    public static function listText(array $parts): string
    {
        return (string) json_encode(
            array_map(static fn (self $part): array => $part->toArray(), array_values($parts)),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * Parts as written: a list of entries with exactly the keys rate, name, items_net,
     * net and tax, each figure an exact decimal of zero or more on the currency's scale
     * (the rate a plain decimal of at most three places), the rates told apart. Two
     * parts or more, or none: a charge at one rate holds none.
     *
     * @param mixed $value A list of entries, or its JSON text; null or '' read as none.
     * @param Currency $currency The money the figures are amounts of: the order's.
     *
     * @return ShippingTaxPart[]|null The parts, in the order written; null when the value is not a list of parts.
     *
     * @since  2.3.0
     */
    public static function listOf(mixed $value, Currency $currency): ?array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $entries = \is_string($value) ? json_decode($value, true) : $value;

        if (!\is_array($entries) || !array_is_list($entries) || \count($entries) === 1) {
            return null;
        }

        $parts = [];
        $rates = [];
        $scale = $currency->getDecimalPlaces();

        foreach ($entries as $entry) {
            if ($entry instanceof self) {
                $entry = $entry->toArray();
            }

            $keys = \is_array($entry) ? array_keys($entry) : [];
            $known = self::KEYS;
            sort($keys);
            sort($known);

            if ($keys !== $known || !\is_string($entry['name'])) {
                return null;
            }

            // A rate is read as written: a plain decimal of at most three places, never rounded into one.
            $rate = \is_string($entry['rate']) ? self::rateText(value: $entry['rate']) : null;
            $rate = $rate !== null && ExactAmount::of($rate)->compare(ExactAmount::of($entry['rate'])) === 0 ? $rate : null;
            $money = [];

            foreach (['items_net', 'net', 'tax'] as $key) {
                $figure = $entry[$key];
                $minor = \is_string($figure) && preg_match('/^\d+(?:\.\d+)?$/D', $figure) === 1
                    ? PublishedDecimal::minorUnits(value: $figure, scale: $scale)
                    : null;

                if ($minor === null) {
                    return null;
                }

                $money[$key] = Money::ofMinor($minor, $currency);
            }

            if ($rate === null || isset($rates[$rate])) {
                return null;
            }

            try {
                $parts[] = new self(rate: $rate, name: $entry['name'], itemsNet: $money['items_net'], net: $money['net'], tax: $money['tax']);
            } catch (InvalidArgumentException) {
                return null;
            }

            $rates[$rate] = true;
        }

        return $parts;
    }

    /**
     * A rate as a part writes it: its exact decimal text, at most three places, never
     * below zero ('24', '6.5', '0'); null when the value is not one.
     *
     * A rate stated with more places (a chain's effective rate, 7.7155) is held at the
     * third place, rounded half away from zero, as an order line's rate column holds it.
     *
     * @param string|int|float $value The rate, in percent.
     *
     * @since  2.3.0
     */
    public static function rateText(string|int|float $value): ?string
    {
        if (\is_string($value) && preg_match('/^\d+(?:\.\d+)?$/D', $value) !== 1) {
            return null;
        }

        if (\is_float($value) && !is_finite($value)) {
            return null;
        }

        $exact = ExactAmount::ofNumber($value)->roundedAt(3);

        return $exact->isNegative() ? null : $exact->text();
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Head;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Helper\PriceUnits;
use Alfa\Component\Alfa\Site\Service\Pricing\PriceResult;

/**
 * A product's price as the visitor reads it on the page, for the data the page carries for search engines and for the
 * services that show a shared link: the final price the price block prints, digit for digit, or none. None where the
 * page shows no such price: no price applies, the shop shows its catalogue only, the visitor's group is not shown the
 * final price, or the price is zero, which the Options may print as a text and no search engine takes for an offer.
 *
 * @since  3.0.0
 */
final class StatedPrice
{
    /**
     * @param string $amount The final price, a plain decimal: 1234.50.
     * @param string $currency Its currency, the three letters of ISO 4217.
     * @param string|null $before The price before the discounts, tax included, as the page prints it beside the final
     *                            one; null when the page prints none or nothing was taken off.
     *
     * @since  3.0.0
     */
    private function __construct(
        public readonly string $amount,
        public readonly string $currency,
        public readonly ?string $before,
    ) {
    }

    /**
     * Whether the visitor's price block prints the final price at all.
     *
     * @param array<string, mixed> $settings The visitor's price settings (PriceSettings::get()).
     *
     * @since  3.0.0
     */
    public static function isShown(array $settings): bool
    {
        return !empty($settings['final_price_show']);
    }

    /**
     * The price the page shows for a result, or null when it shows none.
     *
     * @param PriceResult|null $price The result the page prints ($item->price), null for none.
     * @param array<string, mixed> $settings The visitor's price settings (PriceSettings::get()).
     *
     * @since  3.0.0
     */
    public static function of(?PriceResult $price, array $settings): ?self
    {
        if ($price === null || !$price->isPriced() || !self::isShown($settings) || $price->getTotal()->isZero()) {
            return null;
        }

        $amount = PriceUnits::plain(price: $price, figure: 'final');
        $currency = strtoupper($price->getCurrency()->getCode());

        if (preg_match('/^\d+(?:\.\d+)?$/', $amount) !== 1 || preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            return null;
        }

        $before = !empty($settings['base_price_with_tax_show']) && $price->hasDiscount()
            ? PriceUnits::plain(price: $price, figure: 'base_with_tax')
            : null;

        return new self(amount: $amount, currency: $currency, before: $before !== null && (float) $before > (float) $amount ? $before : null);
    }
}

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Head;

\defined('_JEXEC') or die;

/**
 * A barcode as a global trade item number, told to others only when it is one: 8, 12, 13 or 14 digits (spaces and
 * hyphens between them aside) whose last is the check digit of the others, and none of the numbers the search engines
 * refuse: those each shop gives within its own walls, which name another product in every shop (they begin with 02, 04
 * or 2; of 8 digits, with 0 or 2), and a coupon's (05, 98 or 99).
 *
 * @since  3.0.0
 */
final class Gtin
{
    /**
     * The property of schema.org a barcode is stated in, the one of its length, with its digits.
     *
     * @param string|null $barcode The barcode as the product holds it.
     *
     * @return array<string, string> gtin8, gtin12, gtin13 or gtin14 => the digits; empty when it is no such number.
     *
     * @since  3.0.0
     */
    public static function property(?string $barcode): array
    {
        $digits = (string) preg_replace('/[\s-]+/u', '', (string) $barcode);

        if (preg_match('/^(?:\d{8}|\d{12,14})$/', $digits) !== 1 || !self::checks($digits) || self::reserved($digits)) {
            return [];
        }

        return ['gtin' . \strlen($digits) => $digits];
    }

    /**
     * Whether the last digit is the check digit of the others: the sum of the digits before it, weighted 3 and 1 in
     * turn from the right, made up to a multiple of ten.
     *
     * @param string $digits The number.
     *
     * @since  3.0.0
     */
    private static function checks(string $digits): bool
    {
        $sum = 0;

        foreach (str_split(strrev(substr($digits, 0, -1))) as $place => $digit) {
            $sum += (int) $digit * ($place % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) substr($digits, -1);
    }

    /**
     * Whether the number is one a shop gives within its own walls, or a coupon's.
     *
     * @param string $digits The number.
     *
     * @since  3.0.0
     */
    private static function reserved(string $digits): bool
    {
        return \strlen($digits) === 8
            ? \in_array($digits[0], ['0', '2'], true)
            : preg_match('/^(?:02|04|05|2|98|99)/', substr(str_pad($digits, 14, '0', STR_PAD_LEFT), 1)) === 1;
    }
}

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * An amount written in the browser as the shop writes it on the server: the twin of the component's
 * Currency::format(), read from the currency's data as Currency::toArray() gives it (decimal_places,
 * decimal_separator, thousand_separator, format_pattern, symbol). Rounded half away from zero to the currency's
 * decimals, grouped by thousands, never a minus before a zero, then {number} and {symbol} put in the pattern.
 * Published as Alfa.formatMoney(amount, currency).
 */
(function () {
    'use strict';

    window.Alfa = window.Alfa || {};

    /**
     * The amount as the shop writes it.
     *
     * @param {number} amount The amount.
     * @param {Object} currency The currency, as Currency::toArray() gives it.
     *
     * @return {string} The amount with its separators and symbol, in the currency's pattern.
     */
    window.Alfa.formatMoney = function (amount, currency) {
        var places = Math.max(0, parseInt(currency.decimal_places, 10) || 0);
        var value = Number(amount) || 0;
        // Shifted by its exponent, not multiplied, so 1.005 rounds to 1.01 as on the server.
        var rounded = Number(Math.round(Number(Math.abs(value) + 'e' + places)) + 'e-' + places);
        var parts = rounded.toFixed(places).split('.');
        var whole = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, String(currency.thousand_separator || ''));
        var number = (value < 0 && rounded !== 0 ? '-' : '') + whole
            + (places > 0 ? String(currency.decimal_separator || '') + parts[1] : '');

        return String(currency.format_pattern || '{number}').split('{number}').join(number)
            .split('{symbol}').join(String(currency.symbol || ''));
    };
}());

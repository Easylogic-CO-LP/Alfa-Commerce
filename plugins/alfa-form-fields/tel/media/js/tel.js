/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * alfa-form-fields/tel: client-side glue.
 *
 * 1. Boots intlTelInput on every <input data-tel-input>.
 * 2. Registers `alfatel` with document.formvalidator; mirrors the server-side
 *    AlfatelRule so invalid numbers are blocked the same way both sides.
 * 3. Shows the matching <small data-err="..."> rendered by tmpl/layouts/tel.php
 *    when validation fails. Translations live in PHP (Text::_()), not JS.
 * 4. Posts the full number. With separateDialCode the input holds the NATIONAL
 *    part and the chosen country lives in the widget, so the raw value would
 *    leave without its country. A `formdata` listener on the form rewrites the
 *    entry to iti.getNumber() (E.164) whenever the number is valid; it fires
 *    for every submission and every `new FormData(form)`, form.submit() too.
 *    The server's telephone filter stays the authority for what is stored.
 *
 * Hint-toggle contract:
 *   The layout pre-renders one <small data-err="key" hidden> per error key.
 *   This script never creates hint elements; it only toggles `hidden`.
 *   Add a new error in the layout's $errors map AND mirror the key here.
 *
 * intl-tel-input v18+ API used:
 *   intlTelInput()                     factory; returns the iti instance
 *   iti.isValidNumber()                libphonenumber accept-or-reject
 *   iti.getValidationError()           code from intlTelInputUtils.validationError
 *   iti.getNumberType()                code from intlTelInputUtils.numberType
 *   iti.getSelectedCountryData()       { iso2, name, dialCode }
 *   iti.getNumber()                    E.164 best-effort
 */

(function () {
    'use strict';

    // Showon value reader: ONE line, no engine internals, any load order.
    // Contract: media/com_alfa/js/site/cart/showon.js (queue facade).
    (window.alfaShowOn = window.alfaShowOn || []).push({
        type: 'tel',
        value: function (name, form, surface) {
            // Prefer the surface the reader hands us: a checkout repeats the same
            // names for delivery and invoice, and resolving by name alone would
            // answer for the wrong copy.
            var box = surface || form.querySelector('[data-showon-name="' + name + '"]');
            var i = box ? box.querySelector('input[data-tel-input]') : null;
            var iti = i && i.__iti;

            return iti ? iti.getNumber() : (i ? i.value : null);
        }
    });

    function wrapFor(input) {
        return input.closest('.tel') || input.parentNode;
    }

    function hideAllHints(input) {
        wrapFor(input).querySelectorAll('[data-err]').forEach(h => { h.hidden = true; });
    }

    function showHint(input, key) {
        const wrap = wrapFor(input);
        wrap.querySelectorAll('[data-err]').forEach(h => {
            h.hidden = (h.dataset.err !== key);
        });
    }

    function pickErrorKey(iti, element) {
        // require_mobile takes priority: even a valid number is rejected if
        // it isn't mobile.
        if (element.dataset.requireMobile === '1' && iti.isValidNumber()) {
            const NT = (typeof intlTelInputUtils !== 'undefined') ? intlTelInputUtils.numberType : null;
            const type = iti.getNumberType();
            if (NT && type !== NT.MOBILE && type !== NT.FIXED_LINE_OR_MOBILE) {
                return 'not_mobile';
            }
        }

        // allowed_regions next.
        const allowed = (element.dataset.allowedRegions || '')
            .split(',').map(s => s.trim().toLowerCase()).filter(Boolean);
        if (allowed.length && iti.isValidNumber()) {
            const country = iti.getSelectedCountryData();
            if (country && country.iso2 && !allowed.includes(country.iso2)) {
                return 'bad_region';
            }
        }

        // Generic libphonenumber error.
        const VE = (typeof intlTelInputUtils !== 'undefined') ? intlTelInputUtils.validationError : null;
        const code = iti.getValidationError();
        if (VE) {
            if (code === VE.INVALID_COUNTRY_CODE)   return 'invalid_country';
            if (code === VE.TOO_SHORT)              return 'too_short';
            if (code === VE.TOO_LONG)               return 'too_long';
            if (code === VE.IS_POSSIBLE_LOCAL_ONLY) return 'local_only';
            if (code === VE.INVALID_LENGTH)         return 'invalid_length';
        }
        return 'invalid';
    }

    function boot(input) {
        if (input.__iti) return; // idempotent

        const allowed = (input.dataset.allowedRegions || '')
            .split(',').map(s => s.trim().toLowerCase()).filter(Boolean);

        // intl-tel-input keys countries by LOWERCASE iso2. Uppercase 'GR'
        // silently fails and falls back to 'us'. The region is the server's
        // (the field's Default region, else the shop's default country); with
        // none, no flag is preselected: no country is assumed.
        const initialCountry = (input.dataset.defaultRegion || '').toLowerCase();

        const opts = {
            initialCountry: initialCountry,
            separateDialCode: true,
            strictMode: true,
        };
        if (allowed.length) {
            opts.onlyCountries = allowed;
        }

        const iti = intlTelInput(input, opts);
        input.__iti = iti;

        // Value-change signals (for showon, validation, etc.)
        input.dispatchEvent(new CustomEvent('alfa:field-change', { bubbles: true }));
        var fire = function () { input.dispatchEvent(new CustomEvent('alfa:field-change', { bubbles: true })); };
        input.addEventListener('input', fire);
        input.addEventListener('countrychange', fire);

        // Live UI feedback
        input.addEventListener('input', () => {
            input.classList.remove('invalid');
            hideAllHints(input);
        });
        input.addEventListener('countrychange', () => hideAllHints(input));

        // Visibility sync (for showon-controlled disable)
        // Showon disables our raw <input> when hiding the wrapper to exclude it
        // from form submission/validation. intl-tel-input mirrors disabled state
        // onto its country-selector button at init time only; without this sync,
        // re-showing the field leaves the dropdown frozen.
        const wrapper = input.closest('[data-showon-name]');
        if (wrapper) {
            wrapper.addEventListener('alfa:visibility-change', function (e) {
                iti.setDisabled(!e.detail.visible);
            });
        }
        iti.setDisabled(input.disabled); // initial sync (field may boot while hidden)

        // What the form posts
        // A disabled input is not in the entry list, and set() would put it
        // there, so a field showon has hidden stays out. An invalid or empty
        // number goes as typed, for the server rule to refuse by name.
        var form = input.form;
        if (form) {
            form.addEventListener('formdata', function (event) {
                if (input.disabled || !input.name || (input.value || '').trim() === '') {
                    return;
                }
                if (iti.isValidNumber()) {
                    event.formData.set(input.name, iti.getNumber());
                }
            });
        }
    }

    function registerValidator() {
        // Alfa validate engine (frontend): load-order-independent queue.
        window.alfaValidate = window.alfaValidate || [];
        window.alfaValidate.push({ name: 'alfatel', test: validateTel });

        if (typeof document.formvalidator === 'undefined'
            || typeof document.formvalidator.setHandler !== 'function') {
            // Fix: add "form.validate" to dependencies of this script in joomla.asset.json.
            console.warn('[alfa-form-fields/tel] document.formvalidator unavailable when tel.js ran. '
                + 'Declare "form.validate" as a dependency in media/plg_alfa-form-fields_tel/joomla.asset.json.');
            return;
        }

        // Handler runs for any field with validate="alfatel".
        // Third arg true -> Joomla also calls us on empty values so we can
        // explicitly defer to the `required` attribute.
        document.formvalidator.setHandler('alfatel', validateTel);
    }

    function validateTel(value, element) {
        const trimmed = (value || '').trim();

        if (trimmed === '') {
            hideAllHints(element);
            return !element.hasAttribute('required');
        }

        const iti = element.__iti;
        if (!iti) {
            // Not initialised yet: defer to server-side rule.
            return true;
        }

        if (!iti.isValidNumber()) {
            showHint(element, pickErrorKey(iti, element));
            return false;
        }

        if (element.dataset.requireMobile === '1') {
            const NT   = (typeof intlTelInputUtils !== 'undefined') ? intlTelInputUtils.numberType : null;
            const type = iti.getNumberType();
            if (NT && type !== NT.MOBILE && type !== NT.FIXED_LINE_OR_MOBILE) {
                showHint(element, 'not_mobile');
                return false;
            }
        }

        const allowed = (element.dataset.allowedRegions || '')
            .split(',').map(s => s.trim().toLowerCase()).filter(Boolean);
        if (allowed.length) {
            const country = iti.getSelectedCountryData();
            if (country && country.iso2 && !allowed.includes(country.iso2)) {
                showHint(element, 'bad_region');
                return false;
            }
        }

        hideAllHints(element);
        return true;
    }

    function init() {
        document.querySelectorAll('input[data-tel-input]').forEach(boot);
        registerValidator();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

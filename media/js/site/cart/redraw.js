/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A cart that changes on the page, the same way on every cart surface (the cart page, a cart module, a product's add
 * to cart): the part the server rendered again takes the old one's place with the keyboard's focus kept, and what the
 * cart says about the change is read out by a screen reader. Published as Alfa.cartRedraw(part, html),
 * Alfa.cartRefill(container, html) and Alfa.cartSay(text).
 */
(function () {
    'use strict';

    window.Alfa = window.Alfa || {};

    var region = null;
    var pending = 0;

    /**
     * The page's one region for the cart's words, there before any change: a region drawn with its words already in
     * it is not reliably read. Out of sight, drawn as Joomla's visually-hidden class draws it, whatever the template.
     */
    function ensureRegion() {
        if (region && region.isConnected) {
            return region;
        }

        region = document.createElement('div');
        region.setAttribute('role', 'status');
        region.setAttribute('data-cart-said', '');
        region.style.cssText = 'position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;'
            + 'clip:rect(0,0,0,0);white-space:nowrap;border:0';
        document.body.appendChild(region);

        return region;
    }

    /**
     * Words a screen reader reads out. They land a moment after the region is emptied, so the same words said twice
     * are read twice.
     *
     * @param {string} text The words; empty says nothing.
     */
    window.Alfa.cartSay = function (text) {
        var words = String(text || '').replace(/\s+/g, ' ').trim();
        var live = ensureRegion();

        clearTimeout(pending);
        live.textContent = '';

        if (words !== '') {
            pending = setTimeout(function () {
                live.textContent = words;
            }, 50);
        }
    };

    /**
     * How a control is found again in the part drawn anew: its action, else its name (and value, for a choice among
     * several of one name), else its id.
     *
     * @param {Element} control The control that had the focus.
     *
     * @return {string|null} A selector, or null when nothing names it.
     */
    function keyOf(control) {
        if (control.hasAttribute('data-action')) {
            return '[data-action="' + CSS.escape(control.getAttribute('data-action')) + '"]';
        }

        if (control.hasAttribute('name')) {
            var named = '[name="' + CSS.escape(control.getAttribute('name')) + '"]';

            return control.type === 'radio' || control.type === 'checkbox'
                ? named + '[value="' + CSS.escape(control.value) + '"]'
                : named;
        }

        return control.id ? '#' + CSS.escape(control.id) : null;
    }

    /** The first control of an element the keyboard can reach. */
    function firstControl(element) {
        return element.querySelector('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled])');
    }

    /**
     * Put the part the server rendered again in place of the old one. The control that had the keyboard's focus takes
     * it back in the new part, found in its line (data-line-id) by its key; when its line is gone, the line that took
     * its place offers the same control; a control now off (+ at the largest quantity) hands it to the first control of
     * its line, and the part itself takes it when nothing else can. Focus outside the part is left where it is.
     *
     * @param {Element} part The part as it stands.
     * @param {string} html The part as the server rendered it again.
     *
     * @return {Element|null} The new part, or null when the markup holds none (the old one then stays).
     */
    window.Alfa.cartRedraw = function (part, html) {
        var template = document.createElement('template');
        template.innerHTML = String(html || '').trim();
        var fresh = template.content.firstElementChild;

        if (!part || !fresh) {
            return null;
        }

        var focused = document.activeElement;
        var held = focused !== null && focused !== part && part.contains(focused);
        var key = held ? keyOf(focused) : null;
        var line = held ? focused.closest('[data-line-id]') : null;
        var lines = Array.prototype.slice.call(part.querySelectorAll('[data-line-id]'));
        var place = line ? lines.indexOf(line) : -1;

        part.replaceWith(template.content);

        if (!held && focused !== part) {
            return fresh;
        }

        var scope = fresh;

        if (line) {
            var freshLines = fresh.querySelectorAll('[data-line-id]');
            scope = fresh.querySelector('[data-line-id="' + CSS.escape(line.getAttribute('data-line-id')) + '"]')
                || freshLines[Math.min(place, freshLines.length - 1)]
                || fresh;
        }

        var target = key ? scope.querySelector(key) : null;

        if (target && (target.disabled || target.type === 'hidden')) {
            target = null;
        }

        target = target || (scope !== fresh ? firstControl(scope) : null);

        if (!target) {
            if (!fresh.hasAttribute('tabindex')) {
                fresh.setAttribute('tabindex', '-1');
            }

            target = fresh;
        }

        target.focus();

        return fresh;
    };

    /**
     * Fill a container with what the server rendered for it (an emptied cart): the focus inside it, whose control is
     * gone, goes to the container itself.
     *
     * @param {Element} container The container, kept.
     * @param {string} html Its new content.
     */
    window.Alfa.cartRefill = function (container, html) {
        var held = container.contains(document.activeElement);

        container.innerHTML = html;

        if (held) {
            if (!container.hasAttribute('tabindex')) {
                container.setAttribute('tabindex', '-1');
            }

            container.focus();
        }
    };

    if (document.body) {
        ensureRegion();
    } else {
        document.addEventListener('DOMContentLoaded', ensureRegion);
    }
})();

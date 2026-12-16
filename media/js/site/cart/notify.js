/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The back-in-stock request's window: the notify button (data-action="cart-notify", layout cart.notify) opens the
 * page's one window (data-stock-alert, layout cart.notify_dialog) as a modal dialog for the button's product or
 * variant; the form is sent over the cart's AJAX path (task cart.notify), with the page's token as the add to cart
 * sends it, and the answer is shown in the same window: the taken one in place of the form, a refusal above its
 * buttons. This script builds no markup and no words: they come from the layout and the answer.
 *
 * Keyboard and screen readers: the window is a native modal dialog, so the rest of the page is out of reach while it
 * is open and Escape closes it; it opens on its first field (the sign-in link when the shop asks to sign in), and on
 * closing the focus goes back to the button that opened it, or to that product's button drawn again meanwhile.
 *
 * The unit is the button's: data-item-id, data-combination-id and data-selection (the variant's field => value, sent
 * as sel[field]=value, as the product page states a selection); the server judges the request against the product as
 * the visitor sees it.
 */
(function () {
    'use strict';

    const OPENER = '[data-action="cart-notify"]';
    const DIALOG = '[data-stock-alert]';
    const CLOSE = '[data-action="stock-alert-close"]';

    // The button the window was opened from, and what it names.
    let opener = null;
    let unit = null;

    function dialogOf() {
        return document.querySelector(DIALOG);
    }

    function part(dialog, name) {
        return dialog.querySelector('[data-stock-alert-' + name + ']');
    }

    // A text as UTF-8 in base64, as Joomla reads a return address.
    function base64(text) {
        const bytes = new TextEncoder().encode(text);
        let binary = '';

        bytes.forEach(function (byte) {
            binary += String.fromCharCode(byte);
        });

        return window.btoa(binary);
    }

    function open(button) {
        const dialog = dialogOf();

        if (!dialog || dialog.open) {
            return;
        }

        opener = button;
        unit = {
            item: button.dataset.itemId || '',
            combination: button.dataset.combinationId || '0',
            selection: (function () {
                try {
                    return JSON.parse(button.dataset.selection || '{}') || {};
                } catch (e) {
                    return {};
                }
            })(),
            url: button.dataset.productUrl || window.location.href,
        };

        const product = part(dialog, 'product');

        if (product) {
            product.textContent = button.dataset.productName || '';
        }

        const signIn = part(dialog, 'signin');

        if (signIn) {
            const base = signIn.getAttribute('data-base') || signIn.getAttribute('href') || '';
            signIn.setAttribute('data-base', base);
            signIn.setAttribute('href', base + (base.indexOf('?') === -1 ? '?' : '&') + 'return=' + encodeURIComponent(base64(new URL(unit.url, window.location.href).href)));
        }

        const form = part(dialog, 'form');
        const done = part(dialog, 'done');
        const error = part(dialog, 'error');

        if (form) {
            form.hidden = false;
            form.removeAttribute('aria-busy');
            const consent = form.querySelector('[name="consent"]');

            if (consent) {
                consent.checked = false;
            }
        }

        if (done) {
            done.hidden = true;
        }

        if (error) {
            error.hidden = true;
            error.textContent = '';
        }

        dialog.showModal();

        const first = form ? form.querySelector('input:not([type="hidden"]), select, textarea, button') : signIn;

        if (first) {
            first.focus();
        }
    }

    function close() {
        const dialog = dialogOf();

        if (dialog && dialog.open) {
            dialog.close();
        }
    }

    // Back to the button that opened the window, or to the same product's button drawn again meanwhile.
    function restoreFocus() {
        let target = opener && opener.isConnected ? opener : null;

        if (!target && unit) {
            target = document.querySelector(OPENER + '[data-item-id="' + CSS.escape(unit.item) + '"]');
        }

        if (target) {
            target.focus();
        }

        opener = null;
    }

    async function send(form) {
        const dialog = dialogOf();
        const error = part(dialog, 'error');
        const done = part(dialog, 'done');

        if (!form.checkValidity()) {
            form.reportValidity();

            return;
        }

        const data = new FormData(form);
        data.set('item_id', unit ? unit.item : '');
        data.set('combination_id', unit ? unit.combination : '0');

        Object.keys(unit ? unit.selection : {}).forEach(function (field) {
            data.append('sel[' + field + ']', String(unit.selection[field]));
        });

        const submit = form.querySelector('[type="submit"]');
        form.setAttribute('aria-busy', 'true');

        if (submit) {
            submit.disabled = true;
        }

        let answer = null;

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': (window.Joomla && Joomla.getOptions) ? Joomla.getOptions('csrf.token', '') : '',
                },
            });

            if ((response.headers.get('Content-Type') || '').indexOf('application/json') !== -1) {
                answer = await response.json();
            }
        } catch (e) {
            answer = null;
        }

        form.removeAttribute('aria-busy');

        if (submit) {
            submit.disabled = false;
        }

        if (answer && answer.success) {
            form.hidden = true;

            if (done) {
                done.hidden = false;
                const text = done.querySelector('[tabindex="-1"]') || done;
                text.focus();
            }

            return;
        }

        if (error) {
            error.textContent = (answer && answer.message) ? answer.message : (dialog.getAttribute('data-message-failed') || '');
            error.hidden = false;
        }
    }

    document.addEventListener('click', function (event) {
        const button = event.target.closest(OPENER);

        if (button) {
            event.preventDefault();
            open(button);

            return;
        }

        const dialog = dialogOf();

        if (!dialog || !dialog.open) {
            return;
        }

        // A close control, or a click on the dimmed page around the window.
        if (event.target.closest(CLOSE) || event.target === dialog) {
            close();
        }
    });

    document.addEventListener('submit', function (event) {
        const form = event.target.closest('[data-stock-alert-form]');

        if (form) {
            event.preventDefault();
            send(form);
        }
    });

    document.addEventListener('close', function (event) {
        if (event.target.matches && event.target.matches(DIALOG)) {
            restoreFocus();
        }
    }, true);
})();

/**
 * Alfa Commerce - a discount rule's product lists (Products, Except: products).
 *
 * A row's variant cell lists what its product offers (the whole product, or one of its current variants), so when the
 * row's product changes in its picker, the cell is asked for again: the server draws it with the field's own layout
 * (task=discount.variantCell, the address on the cell) and the script swaps it in. The script builds no markup and
 * keeps nothing: a row whose answer fails keeps the cell it had, an answer for a product the row no longer holds is
 * dropped, and the save judges what is posted.
 */
(function () {
    'use strict';

    document.addEventListener('change', function (event) {
        const input = event.target;

        if (!(input instanceof HTMLInputElement) || !input.matches('.js-input-value') || !/\[item_id\]$/.test(input.name)) {
            return;
        }

        const row = input.closest('.subform-repeatable-group');
        const cell = row ? row.querySelector('[data-discount-variant]') : null;

        if (!cell || !cell.dataset.url) {
            return;
        }

        const asked = input.value || '0';
        const address = new URL(cell.dataset.url, window.location.href);
        address.searchParams.set('item_id', asked);
        address.searchParams.set('control', input.name.replace(/\[item_id\]$/, ''));

        fetch(address.toString(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (response) {
                return response.ok ? response.json() : null;
            })
            .then(function (answer) {
                if (!answer || !answer.success || !answer.data || typeof answer.data.html !== 'string') {
                    return;
                }

                // The row's product changed again while this answer was on its way: the later answer draws the cell.
                const current = row.querySelector('[data-discount-variant]');

                if ((input.value || '0') !== asked || !current) {
                    return;
                }

                const drawn = document.createElement('template');
                drawn.innerHTML = answer.data.html;
                const fresh = drawn.content.querySelector('[data-discount-variant]');

                if (fresh) {
                    current.replaceWith(fresh);
                }
            })
            .catch(function () {
                // The cell keeps what it showed; the save judges what is posted.
            });
    });
})();

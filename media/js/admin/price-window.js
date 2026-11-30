/**
 * Alfa: the items list's price window.
 *
 * A product's Price in the items list opens its price window in the shared action frame (actions.js,
 * data-action-frame-link). This file runs on both sides:
 *
 *   the window   after a save it sends the list the product's figure, as the list's own layout drew it on the
 *                server ([data-price-window-figure]); its Close button closes the frame, or goes back to the
 *                products when the window was opened on its own page;
 *   the list     the figure sent by the window it opened replaces the product's Price cell
 *                ([data-inline-cell="price"][data-id]), as the list's other refreshed cells are replaced.
 *
 * @package     Alfa.Component
 * @subpackage  Administrator.JavaScript
 * @author      Agamemnon Fakas <info@easylogic.gr>
 * @copyright   (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE
 *
 * @since  2.3.0
 */
(() => {
    'use strict';

    if (window.alfaPriceWindowInit) {
        return;
    }

    window.alfaPriceWindowInit = true;

    const origin = window.location.origin;
    const framed = window.parent && window.parent !== window;

    // The list: a figure from the window this page opened, and from no other frame or page.
    window.addEventListener('message', (event) => {
        const message = event.data || {};

        if (event.origin !== origin || message.messageType !== 'alfa:item-price' || typeof message.html !== 'string') {
            return;
        }

        const frame = document.querySelector('#action-frame-modal .action-frame');

        if (!frame || event.source !== frame.contentWindow) {
            return;
        }

        const cell = document.querySelector('[data-inline-cell="price"][data-id="' + parseInt(message.id, 10) + '"]');

        if (cell) {
            cell.outerHTML = message.html;
        }
    });

    // The window: back from a save, the product's figure goes to the list behind it.
    const sendFigure = () => {
        const figure = document.querySelector('template[data-price-window-figure]');

        if (figure && framed) {
            window.parent.postMessage({
                messageType: 'alfa:item-price',
                id: figure.dataset.id,
                html: figure.innerHTML.trim(),
            }, origin);
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', sendFigure);
    } else {
        sendFigure();
    }

    // The window's Close: the frame closes; on a page of its own, back to the products.
    document.addEventListener('click', (event) => {
        const close = event.target.closest('[data-price-window-close]');

        if (!close) {
            return;
        }

        event.preventDefault();

        if (framed) {
            window.parent.postMessage({ messageType: 'alfa:action-frame', reload: false }, origin);
        } else if (close.dataset.priceWindowClose) {
            window.location.href = close.dataset.priceWindowClose;
        }
    });
})();

/**
 * Alfa: the items list's windows, the price window and the stock window.
 *
 * A product's Price, or the Stock of a product with variants, in the items list opens its window in the shared action
 * frame (actions.js, data-action-frame-link). This file runs on both sides:
 *
 *   the window   after a save it sends the list the product's cells, as the list's own layouts drew them on the server
 *                (template[data-item-window-cell], each named by the cell it replaces); its Close button closes the
 *                frame, or goes back to the products when the window was opened on its own page;
 *   the list     the cells sent by the window it opened replace the product's cells ([data-inline-cell][data-id]), as
 *                the list's other refreshed cells are replaced.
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

    if (window.alfaItemWindowInit) {
        return;
    }

    window.alfaItemWindowInit = true;

    const origin = window.location.origin;
    const framed = window.parent && window.parent !== window;

    // The list: cells from the window this page opened, and from no other frame or page.
    window.addEventListener('message', (event) => {
        const message = event.data || {};

        if (event.origin !== origin || message.messageType !== 'alfa:item-cells' || !message.cells || typeof message.cells !== 'object') {
            return;
        }

        const frame = document.querySelector('#action-frame-modal .action-frame');

        if (!frame || event.source !== frame.contentWindow) {
            return;
        }

        const id = parseInt(message.id, 10);

        Object.keys(message.cells).forEach((name) => {
            if (!/^[a-z]+$/.test(name) || typeof message.cells[name] !== 'string') {
                return;
            }

            const cell = document.querySelector('[data-inline-cell="' + name + '"][data-id="' + id + '"]');

            if (cell) {
                cell.outerHTML = message.cells[name];
            }
        });
    });

    // The window: back from a save, the product's cells go to the list behind it.
    const sendCells = () => {
        const templates = document.querySelectorAll('template[data-item-window-cell]');

        if (!templates.length || !framed) {
            return;
        }

        const cells = {};

        templates.forEach((template) => {
            cells[template.dataset.itemWindowCell] = template.innerHTML.trim();
        });

        window.parent.postMessage({
            messageType: 'alfa:item-cells',
            id: templates[0].dataset.id,
            cells,
        }, origin);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', sendCells);
    } else {
        sendCells();
    }

    // The window's Close: the frame closes; on a page of its own, back to the products.
    document.addEventListener('click', (event) => {
        const close = event.target.closest('[data-item-window-close]');

        if (!close) {
            return;
        }

        event.preventDefault();

        if (framed) {
            window.parent.postMessage({ messageType: 'alfa:action-frame', reload: false }, origin);
        } else if (close.dataset.itemWindowClose) {
            window.location.href = close.dataset.itemWindowClose;
        }
    });
})();

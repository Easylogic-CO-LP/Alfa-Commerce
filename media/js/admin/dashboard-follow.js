/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The Dashboard following the checks it shows running.
 *
 * While the top line ([data-dashboard-checks]) names runs (data-running, their ids), the page asks the server every
 * data-pause milliseconds while it is shown whether any of them has ended: a POST with the session token in its body.
 * When one has, the answer carries the top line and every surface drawn again by their own layouts on the server, and
 * the charts' data: each takes its place ([data-dashboard-surface]), the charts are drawn again, and the page goes on
 * with the runs the new line names, so each tile shows its new result as its check ends and nothing else moves. It
 * stops when no run is left, when an answer is a refusal (its sentence is said on the line: the page outlived the
 * session, a right taken away; Alfa.refusal), and after data-cap milliseconds (the next page load follows again). A run that waits for its start (data-starts-in milliseconds ahead) is first asked about at that moment, and
 * the cap counts from then; each line put in place is followed so, from its own data-starts-in, and a page shown again
 * after it was hidden begins a new stretch. The runs are worked by the runner (the staff kick of the open page, the
 * schedule), never by this script, and it builds no markup.
 */
(() => {
    'use strict';

    const visible = () => document.visibilityState === 'visible';
    const line = () => document.querySelector('[data-dashboard-checks]');
    let startedAt = 0;

    // What the server drew again takes its place: every surface, the charts' data with the charts drawn again, the line.
    const place = (data) => {
        Object.keys(data.surfaces || {}).forEach((surface) => {
            const node = document.querySelector('[data-dashboard-surface="' + surface + '"]');

            if (node && typeof data.surfaces[surface] === 'string') {
                node.innerHTML = data.surfaces[surface];
            }
        });

        if (data.charts && window.Joomla && typeof Joomla.loadOptions === 'function') {
            Joomla.loadOptions({ 'com_alfa.charts': data.charts });
            document.dispatchEvent(new CustomEvent('alfa:charts-changed'));
        }

        const current = line();

        if (current && typeof data.line === 'string') {
            current.outerHTML = data.line;
        }
    };

    // The next ask after the line's pause, once the page is shown.
    const later = (delay) => {
        window.setTimeout(() => {
            if (visible()) {
                ask();

                return;
            }

            // Shown again: a new stretch of asking.
            const shown = () => {
                if (visible()) {
                    document.removeEventListener('visibilitychange', shown);
                    startedAt = Date.now();
                    ask();
                }
            };

            document.addEventListener('visibilitychange', shown);
        }, delay);
    };

    const ask = () => {
        const current = line();
        const running = current ? (current.getAttribute('data-running') || '').trim() : '';
        const cap = current ? Number(current.getAttribute('data-cap')) || 0 : 0;

        if (running === '' || !current.getAttribute('data-url') || (cap > 0 && Date.now() - startedAt > cap)) {
            return;
        }

        const body = new FormData();
        body.set('jobs', running);
        body.set(current.getAttribute('data-token'), '1');

        fetch(current.getAttribute('data-url'), {
            method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json' },
        })
            .then((response) => response.json())
            .then((reply) => {
                if (!reply || !reply.success || !reply.data) {
                    if (reply && reply.success === false) {
                        Alfa.refusal.show(current, reply.message);
                    }

                    return;
                }

                // A run ended: what the server drew takes its place, and its line is followed from its own start.
                if (reply.data.ended) {
                    place(reply.data);
                    follow();

                    return;
                }

                const next = line();

                later(Number(next && next.getAttribute('data-pause')) || 3000);
            })
            // An ask that did not answer (the network, a restart): ask again a little later.
            .catch(() => later(5000));
    };

    // The line's runs followed: from the start of the first one that waits for it, else at once; the cap from then.
    function follow() {
        const current = line();

        if (!current || (current.getAttribute('data-running') || '').trim() === '') {
            return;
        }

        const wait = Number(current.getAttribute('data-starts-in')) || 0;
        startedAt = Date.now() + wait;
        later(wait + (Number(current.getAttribute('data-pause')) || 3000));
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', follow);
    } else {
        follow();
    }
})();

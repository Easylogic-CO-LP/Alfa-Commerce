/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Alfa Commerce - the discount form's reach check, done on demand.
 *
 * The form's card renders with the check last done, or with a line that says it was not done yet. The Reach button's
 * menu item Check again (data-discount-reach-ask) POSTs to the rule's own action (the card's data-url, the form token
 * in the body). The answer is either done, with the check's markup rendered on the server, put in the card's body, or
 * working: the rule's job does the check in the background, the card says how far it is and asks again after the
 * answer's retry_after seconds (never sooner than a second), until done. The card's tab is brought forward so the
 * answer is seen. Check again takes no second click while an answer is awaited; a failure leaves one sentence in the
 * body. The script fills the card's own elements and builds no markup.
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const card = document.querySelector('[data-discount-reach]');
        const trigger = document.querySelector('[data-discount-reach-ask]');

        if (!card || !trigger) {
            return;
        }

        const body = card.querySelector('[data-reach-body]');
        const working = card.querySelector('[data-reach-working]');

        if (!body || !working) {
            return;
        }

        let started = 0;
        let busy = false;

        function settle() {
            busy = false;
            trigger.disabled = false;
        }

        function fail(text) {
            body.textContent = text || card.getAttribute('data-failed') || '';
            working.hidden = true;
            settle();
        }

        // The tab the card sits in, brought forward when another one is open.
        function showCard() {
            const panel = card.closest('joomla-tab-element');

            if (panel && panel.id && !panel.hasAttribute('active')) {
                const tab = document.querySelector('button[aria-controls="' + panel.id + '"]');

                if (tab) {
                    tab.click();
                }
            }

            card.scrollIntoView({ block: 'nearest' });
        }

        function ask() {
            started = Date.now();
            const form = new FormData();
            form.append('id', card.getAttribute('data-id'));
            form.append(card.getAttribute('data-token'), '1');

            fetch(card.getAttribute('data-url'), { method: 'POST', body: form, credentials: 'same-origin', headers: { Accept: 'application/json' } })
                .then(function (response) { return response.json(); })
                .then(function (reply) {
                    if (!reply || !reply.success || !reply.data) {
                        fail(reply && reply.message);
                        return;
                    }

                    if (reply.data.state === 'working') {
                        // The text is a language string with sprintf's placeholders: %d is the percent, %% a percent sign.
                        working.textContent = (card.getAttribute('data-working') || '').replace('%d', String(Number(reply.data.percent) || 0)).replace('%%', '%');
                        working.hidden = false;
                        const delay = Math.max(1000 * (Number(reply.data.retry_after) || 0), 1000 - (Date.now() - started));
                        window.setTimeout(ask, Math.max(0, delay));
                        return;
                    }

                    if (typeof reply.data.html !== 'string') {
                        fail('');
                        return;
                    }

                    body.innerHTML = reply.data.html;
                    working.hidden = true;
                    settle();
                })
                .catch(function () { fail(''); });
        }

        trigger.addEventListener('click', function (event) {
            event.preventDefault();

            if (busy) {
                return;
            }

            busy = true;
            trigger.disabled = true;
            working.textContent = card.getAttribute('data-checking') || '';
            working.hidden = false;
            showCard();
            ask();
        });
    });
})();

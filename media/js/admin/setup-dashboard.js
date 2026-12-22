/**
 * Alfa Admin: Setup checklist card (dashboard)
 * LAYOUT-DRIVEN component. The whole card is server-rendered as one
 * `.setup-card` node by the `setup.card` layout; this script never builds
 * content; refresh re-fetches that same layout and swaps the node in place.
 * Presentation state is declarative (`data-state="open|collapsed"`): the CSS shows
 * and hides regions from it, this script flips the attribute, persists the choice
 * per user (server-side, never localStorage) and keeps it on every card it swaps in.
 *
 * Tour buttons on the rows are NOT handled here: `.button-start-guidedtour` is the
 * core Guided Tours click contract (plg_system_guidedtours owns it).
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 * @since  2.0.0
 */
(function () {
    'use strict';

    /**
     * Joomla.getOptions key the dashboard template publishes endpoints/token under.
     */
    var OPTIONS_KEY = 'com_alfa.setup';

    /**
     * The contract with the `setup.card` layout. Every selector and state token the
     * script touches lives here: change the markup, change one line.
     */
    var SEL = {
        root:            '.setup-card',        // component wrapper (the swapped node)
        refresh:         '[data-action="refresh"]', // re-evaluate now
        collapse:        '[data-action="collapse"]',
        expand:          '[data-action="expand"]',
        review:          '[data-action="setup-review"]', // the title tick, shown once setup is done
        cta:             'a.setup-cta',        // row deep link -> opens in the iframe modal
        item:            'li.setup-item',      // one checklist row, the scope of its own answers
        provision: '[data-action="provision"]', // row one-click auto-fix
        ignore:    '[data-action="ignore"]',    // row: leave a recommended or optional step out of the count
        showAgain: '[data-action="show-again"]', // ignored row: back into its tier
        stateAttr: 'data-state'                 // 'open' | 'collapsed'
    };

    /**
     * The shared iframe modal actions.js builds (Alfa.openActionFrame); closing it
     * is our cue that a setup task may have been completed.
     */
    var FRAME_MODAL_ID = 'action-frame-modal';

    /**
     * While the checklist's job runs, the card asks for itself again this often, and at most this many times; a
     * page left open longer shows the card of its last answer, and the next page load the kept checklist.
     */
    var FOLLOW_MS = 2500;
    var FOLLOW_MOST = 120;
    var followed = 0;
    var followTimer = null;

    /**
     * The inside of the last card the server sent, as it was parsed (before the page turned it into live elements):
     * a follow-up answer that says the same leaves the card on the page as it is.
     */
    var lastInside = null;

    var opts; // resolved script options (cardUrl, stateUrl, token)

    /**
     * The current card node (reassigned on every refresh swap).
     *
     * @return {Element|null}
     */
    function root() {
        return document.querySelector(SEL.root);
    }

    /**
     * Persist the user's presentation state; fire-and-forget.
     *
     * @param {string} state 'open' | 'collapsed'
     */
    function saveState(state) {
        var body = new URLSearchParams();

        body.set('state', state);
        body.set(opts.token, '1');

        fetch(opts.stateUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString()
        })
            .then(Alfa.refusal.read)
            .then(function (answer) {
                // Refused (the page outlived the session, a right taken away): said as the card's other failures are,
                // since the card stays as it was clicked only until the next page.
                if (answer.success === false && window.Alfa && typeof Alfa.notify === 'function') {
                    Alfa.notify(answer.message, 'error');
                }
            })
            .catch(function () { /* not answered at all (the network): a lost preference is not worth a notice */ });
    }

    /**
     * Flip the declarative state on the node and persist it.
     *
     * @param {string} state 'open' | 'collapsed'
     */
    function setState(state) {
        var node = root();

        if (!node) {
            return;
        }

        node.setAttribute(SEL.stateAttr, state);
        saveState(state);
    }

    /**
     * Replace the card node with a freshly rendered one (the single render path). The card stays open or folded as
     * it was: the server draws a checklist with every step done hidden behind the title's tick, which is how a page
     * shows it, and a card on the page closes only when the person closes it. A follow-up answer that says the same
     * as the card before it changes nothing on the page: the steps stay as they are, with a choice being made in a
     * row, the focus and the pointer; only the attributes the following reads are taken over (when the run starts).
     *
     * @param {string}  html  The setup.card layout output.
     * @param {boolean} quiet Whether it answers a follow-up of the run, which nobody clicked.
     */
    function swapCard(html, quiet) {
        var holder = document.createElement('div');

        holder.innerHTML = html;

        var fresh = holder.querySelector(SEL.root);
        var stale = root();

        if (fresh && stale) {
            var inside = fresh.innerHTML;
            var shown = stale.getAttribute(SEL.stateAttr);

            if (shown === 'open' || shown === 'collapsed') {
                fresh.setAttribute(SEL.stateAttr, shown);
            }

            if (quiet && inside === lastInside) {
                stale.setAttribute('data-checking', fresh.getAttribute('data-checking') || '0');
                stale.setAttribute('data-starts-in', fresh.getAttribute('data-starts-in') || '0');
            } else {
                stale.replaceWith(fresh);
            }

            lastInside = inside;
        }

        follow();
    }

    /**
     * While the card says the checklist's job is running, the page runs it and asks for the card again (the kept
     * checklist, no new run), so the steps tick themselves off when the run ends. The first time at once after the
     * card came, then FOLLOW_MS apart; a job that waits for a start ahead (data-starts-in, milliseconds) from that
     * start. Asked quietly: the card is not dimmed, Alfa's loader stands over the steps while they are checked.
     */
    function follow() {
        var node = root();

        if (followTimer !== null) {
            window.clearTimeout(followTimer);
            followTimer = null;
        }

        if (!node || node.getAttribute('data-checking') !== '1' || followed >= FOLLOW_MOST) {
            return;
        }

        followTimer = window.setTimeout(function () {
            followTimer = null;
            followed++;
            runThenAsk();
        }, (Number(node.getAttribute('data-starts-in')) || 0) + (followed === 0 ? 0 : FOLLOW_MS));
    }

    /**
     * Work what is due with the runner's staff tick, the request an open administrator page keeps the shop's
     * background work going with, then ask for the card quietly. A tick refused or not answered (the session ended,
     * the runner paused for an update) still asks for the card, which says where the kept checklist stands.
     */
    function runThenAsk() {
        var body = new URLSearchParams();

        body.set(opts.token, '1');

        fetch(opts.tickUrl, { method: 'POST', body: body, credentials: 'same-origin' })
            .catch(function () { /* the card is asked for all the same */ })
            .then(function () {
                requestCard(opts.cardUrl + '&follow=1', null, null, true);
            });
    }

    /**
     * Ask the server for a fresh card: GET re-evaluates, POST performs the given
     * body's action first (a provision); then swap it in.
     *
     * @param {string}                 url     Endpoint returning the card layout.
     * @param {URLSearchParams|null}   body    POST body; null for a plain GET.
     * @param {Element|null}           [trigger] The clicked control, marked busy for
     *                                           the request's lifetime so the merchant
     *                                           can see it is actually working.
     * @param {boolean}                [quiet]  A follow-up of the run: the card is not
     *                                          dimmed while it is asked for, and stays
     *                                          as it is when the answer is the same.
     */
    function requestCard(url, body, trigger, quiet) {
        var node = root();

        if (!node) {
            return;
        }

        if (!quiet) {
            // A request the person made begins a new follow of the run it may owe.
            followed = 0;
            node.classList.add('is-busy');
        }

        if (trigger && window.Alfa && Alfa.loader) {
            Alfa.loader.showIn(trigger);
        }

        var init = { headers: { 'X-Requested-With': 'fetch' } };

        if (body) {
            body.set(opts.token, '1');
            init.method = 'POST';
            init.headers['Content-Type'] = 'application/x-www-form-urlencoded';
            init.body = body.toString();
        }

        fetch(body ? url : url + '&' + opts.token + '=1', init)
            .then(function (response) {
                // A refusal's body is server text (a raw exception, or a whole error
                // page with its markup), so it is never read: the operator gets the
                // translated notice below instead.
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }

                return response.text();
            })
            .then(function (html) {
                swapCard(html, quiet === true);
            })
            .catch(function () {
                var stale = root();

                if (stale) {
                    stale.classList.remove('is-busy');
                }

                if (window.Alfa && typeof Alfa.notify === 'function') {
                    Alfa.notify(Joomla.Text._('COM_ALFA_SETUP_REQUEST_FAILED'), 'error');
                }
            })
            .finally(function () {
                // On success the card node (and this button with it) has already
                // been replaced, so this only matters on the failure path. Restoring
                // a detached node is harmless.
                if (trigger && window.Alfa && Alfa.loader) {
                    Alfa.loader.hideIn(trigger);
                }
            });
    }

    /**
     * Ask for the checklist to be checked again (a run of its job, due now) and swap the card in place; the card then
     * follows the run.
     */
    function refresh(trigger) {
        requestCard(opts.cardUrl, null, trigger);
    }


    /**
     * One delegated click handler on the document: survives every node swap.
     *
     * @param {Event} event
     */
    function onClick(event) {
        // The title tick lives outside the card (it is the only control that does),
        // so it is answered before the "inside the card" guard below.
        if (event.target.closest(SEL.review)) {
            setState('open');

            return;
        }

        if (!event.target.closest(SEL.root)) {
            return;
        }

        // Row deep links open in the shared iframe modal (the payment/shipment popup
        // pattern) so the merchant never leaves the setup; plain navigation stays
        // the fallback when actions.js isn't around.
        var cta = event.target.closest(SEL.cta);

        if (cta) {
            if (window.Alfa && typeof Alfa.openActionFrame === 'function') {
                event.preventDefault();

                // Opened WHOLE, not with `tmpl=component`: that template carries no
                // toolbar module position, so the screen used to arrive with no Save
                // and no New. The frame hides the navigation chrome with frame.css
                // instead and keeps the toolbar (Alfa.dressActionFrame).
                Alfa.openActionFrame(cta.getAttribute('href'), cta.getAttribute('data-frame-title') || '');
            }

            return;
        }

        var provision = event.target.closest(SEL.provision);

        if (provision) {
            var provisionBody = new URLSearchParams();

            provisionBody.set('check', provision.getAttribute('data-check') || '');

            // A row may ask something before its fix runs (which menu to build in).
            // Matched on the ROW's own class, not on `[data-check]`: the button
            // carries that attribute too, so `closest` answered with the button
            // itself, the `<select>` beside it was never found, and every fix ran
            // with no answers: the merchant picked a menu and the storefront pages
            // went into a freshly created "Alfa Commerce" one regardless.
            var row = provision.closest(SEL.item);

            if (row) {
                row.querySelectorAll('[data-provision-answer]').forEach(function (field) {
                    provisionBody.set('answer[' + field.getAttribute('data-provision-answer') + ']', field.value || '');
                });
            }
            followed = 0;
            requestCard(opts.provisionUrl, provisionBody, provision);

            return;
        }

        var ownChoice = event.target.closest(SEL.ignore) || event.target.closest(SEL.showAgain);

        if (ownChoice) {
            var choiceBody = new URLSearchParams();

            choiceBody.set('owner', ownChoice.getAttribute('data-owner') || '');
            choiceBody.set('check', ownChoice.getAttribute('data-check') || '');
            requestCard(ownChoice.matches(SEL.ignore) ? opts.ignoreUrl : opts.showAgainUrl, choiceBody, ownChoice);

            return;
        }

        if (event.target.closest(SEL.refresh)) {
            refresh(event.target.closest(SEL.refresh));
        } else if (event.target.closest(SEL.collapse)) {
            setState('collapsed');
        } else if (event.target.closest(SEL.expand)) {
            setState('open');
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        opts = window.Joomla && Joomla.getOptions ? Joomla.getOptions(OPTIONS_KEY) : null;

        if (!opts || !root()) {
            return;
        }

        document.addEventListener('click', onClick);

        // A card printed while the checklist's job runs follows it from the start.
        follow();

        // Whatever happened inside the iframe modal, the truth may have changed:
        // re-evaluate when it closes so the row ticks itself off immediately.
        document.addEventListener('hidden.bs.modal', function (event) {
            if (event.target && event.target.id === FRAME_MODAL_ID && root()) {
                refresh();
            }
        });
    });
}());

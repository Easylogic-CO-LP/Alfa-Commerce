/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A discount rule's Try on a product. Its Reach menu's Try on a product opens the popup (the layout discount.try); the
 * popup's Try it posts the popup's product, visitor and language, with the saved rule's id and the form's token (the
 * popup's data-id and data-token), to its address (the task discount.trial), and puts the markup it answers in
 * [data-discount-trial-answer]. Nothing of the rule's form is posted: the trial reads the rule as last saved. A refusal
 * or an error is said in that box, in place of what it showed, never in Joomla's message area of the page behind the
 * popup: the answer's own sentence (no product chosen, the visitor's group gone, the form's token or the right refused
 * by the server, the trial's own failure), an answer that cannot be read says COM_ALFA_ANSWER_UNREADABLE
 * (Alfa.refusal.read), and no answer at all (the network) says COM_ALFA_DISCOUNT_TRIAL_FAILED. Nothing it shows is
 * made here: the markup is the server's. Each opening clears the answer of the last trial.
 *
 *   Try it with no product chosen                         -> the box: Choose the product to try the rule on.
 *   Try it after the session ended (status 403)           -> the box: The security token did not match...
 */
(() => {
    'use strict';

    const ready = (fn) => {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    };

    ready(() => {
        const trial = document.querySelector('[data-discount-trial]');
        const popup = trial ? trial.closest('.modal') : null;

        if (!trial) {
            return;
        }

        const button = trial.querySelector('[data-discount-trial-run]');
        const answer = trial.querySelector('[data-discount-trial-answer]');

        // A refusal or an error, in the answer box in place of what it showed.
        const failed = (message) => {
            const said = document.createElement('div');

            said.className = 'alert alert-danger small mb-2';
            said.setAttribute('role', 'alert');
            said.textContent = message || Joomla.Text._('COM_ALFA_DISCOUNT_TRIAL_FAILED');
            answer.replaceChildren(said);
        };

        if (popup) {
            popup.addEventListener('show.bs.modal', () => {
                answer.innerHTML = '';
            });
        }

        button.addEventListener('click', () => {
            const data = new FormData(trial);

            data.set('id', trial.getAttribute('data-id'));
            data.append(trial.getAttribute('data-token'), '1');
            button.disabled = true;

            fetch(trial.getAttribute('data-address'), { method: 'POST', body: data, credentials: 'same-origin' })
                .then(Alfa.refusal.read)
                .then((reply) => {
                    if (!reply.success || !reply.data) {
                        failed(reply.message);

                        return;
                    }

                    answer.innerHTML = reply.data.trial;
                })
                .catch(() => failed(''))
                .finally(() => {
                    button.disabled = false;
                });
        });
    });
})();

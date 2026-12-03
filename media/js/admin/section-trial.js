/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A page section's Try on a product (the layout pagesection.try). Its button posts the section's form as it stands,
 * with the text each of the section's editors holds then (under its textarea's name: the editors whose id starts with
 * the box's data-editor), to the box's address (the task pagesection.trial), and puts the markup it answers in
 * [data-section-trial-answer]. A refusal or a failure is said in Joomla's message area; the box keeps what it showed.
 * Nothing it shows is made here: the markup is the server's.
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
        const box = document.querySelector('[data-section-trial]');
        const form = box ? box.closest('form') : null;

        if (!box || !form) {
            return;
        }

        const button = box.querySelector('[data-section-trial-run]');
        const answer = box.querySelector('[data-section-trial-answer]');
        const prefix = box.getAttribute('data-editor') + '_';
        let editors = null;

        import('editor-api').then((module) => {
            editors = module.JoomlaEditor;
        }).catch(() => {
            editors = null;
        });

        const failed = (message) => {
            Joomla.renderMessages({ error: [message || Joomla.Text._('COM_ALFA_PAGESECTION_TRIAL_FAILED')] });
        };

        button.addEventListener('click', () => {
            const data = new FormData(form);

            // The address names the task: the form's own task field must not stand for it.
            data.delete('task');
            data.append(box.getAttribute('data-token'), '1');

            if (editors) {
                Object.keys(editors.instances).filter((id) => id.startsWith(prefix)).forEach((id) => {
                    const textarea = document.getElementById(id);

                    if (textarea && textarea.name) {
                        data.set(textarea.name, editors.instances[id].getValue());
                    }
                });
            }

            button.disabled = true;

            fetch(box.getAttribute('data-address'), { method: 'POST', body: data, credentials: 'same-origin' })
                .then((response) => response.json())
                .then((reply) => {
                    if (!reply || !reply.success || !reply.data) {
                        failed(reply && reply.message);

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

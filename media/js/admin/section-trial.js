/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * A page section's Try on a product. The button above the editor (the layout pagesection.try_open) opens the popup
 * (the layout pagesection.try) and chooses in its Language list the editor tab open then. The popup's Try it posts the
 * section's form as it stands, with the text each of the section's editors holds then (under its textarea's name: the
 * editors whose id starts with the button's data-editor), and the popup's product, visitor and language, to the
 * button's address (the task pagesection.trial), and puts the markup it answers in [data-section-trial-answer]. A
 * refusal or a failure is said in Joomla's message area; the box keeps what it showed. Nothing it shows is made here:
 * the markup is the server's.
 *
 *   The editor on its Greek tab, Try on a product         -> Language: Ελληνικά, chosen
 *   English chosen instead, Try it                        -> jform[trial_language] en_gb
 *   A shop of one language: no list                       -> nothing posted, the trial reads that language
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
        const opener = document.querySelector('[data-section-trial-open]');
        const form = opener ? opener.closest('form') : null;
        const popup = opener ? document.querySelector(opener.getAttribute('data-bs-target')) : null;
        const trial = popup ? popup.querySelector('[data-section-trial]') : null;

        if (!form || !trial) {
            return;
        }

        const button = trial.querySelector('[data-section-trial-run]');
        const answer = trial.querySelector('[data-section-trial-answer]');
        const prefix = opener.getAttribute('data-editor') + '_';
        const languages = trial.querySelector('select[name$="[trial_language]"]');
        let editors = null;

        import('editor-api').then((module) => {
            editors = module.JoomlaEditor;
        }).catch(() => {
            editors = null;
        });

        // The language of the editor tab open now: its editor's textarea (jform_body_en_gb) is in the open language
        // tab; on a shop of one language the editor has no language tabs, and its one textarea is the language.
        const openLanguage = () => {
            const areas = Array.from(form.querySelectorAll('textarea[id^="' + prefix + '"]'));
            const open = areas.find((area) => {
                const tab = area.closest('joomla-tab-element');

                return areas.length === 1 || (tab !== null && tab.hasAttribute('active') && tab.id.endsWith(area.id));
            });

            return open ? open.id.slice(prefix.length) : '';
        };

        const failed = (message) => {
            Joomla.renderMessages({ error: [message || Joomla.Text._('COM_ALFA_PAGESECTION_TRIAL_FAILED')] });
        };

        // Each opening chooses the language open then, when the list has it: an answer of another language is not left
        // showing.
        opener.addEventListener('click', () => {
            const open = openLanguage();

            if (languages && Array.from(languages.options).some((option) => option.value === open)) {
                languages.value = open;
            }

            answer.innerHTML = '';
        });

        button.addEventListener('click', () => {
            const data = new FormData(form);

            // The address names the task: the form's own task field must not stand for it.
            data.delete('task');
            data.append(opener.getAttribute('data-token'), '1');
            new FormData(trial).forEach((value, name) => {
                data.set(name, value);
            });

            if (editors) {
                Object.keys(editors.instances).filter((id) => id.startsWith(prefix)).forEach((id) => {
                    const textarea = document.getElementById(id);

                    if (textarea && textarea.name) {
                        data.set(textarea.name, editors.instances[id].getValue());
                    }
                });
            }

            button.disabled = true;

            fetch(opener.getAttribute('data-address'), { method: 'POST', body: data, credentials: 'same-origin' })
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

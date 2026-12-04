/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The Variables panel beside a page section's editor (the layout pagesection.variables). Its buttons carry Joomla's
 * editor actions (insert, modal), which Joomla's editor script runs on the active editor; this script only:
 *   - makes the section's editor the active one as a button of the panel is pressed or reached by the keyboard: the
 *     one whose language tab is shown, among the editors whose id starts with the panel's data-editor;
 *   - hides the variables whose data-variable-search does not hold what the panel's search box holds, and a group
 *     left with none;
 *   - asks the form's address (data-refresh) for the panel's fields, the reach count and the checks again when the
 *     section's categories, its subcategories switch, its excluded categories or its placement change, posting them
 *     with the text each of the section's editors holds then (under its textarea's name), and puts the markup it
 *     answers in [data-section-fields], [data-section-reach] and [data-section-checks].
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

    const WATCHED = ['jform[categories][]', 'jform[with_subcategories]', 'jform[excluded_categories][]', 'jform[placement]'];

    ready(() => {
        const panel = document.querySelector('[data-section-variables]');

        if (!panel) {
            return;
        }

        const prefix = panel.getAttribute('data-editor') + '_';
        const form = panel.closest('form');
        const search = panel.querySelector('[data-variables-search]');
        let editors = null;

        import('editor-api').then((module) => {
            editors = module.JoomlaEditor;
        }).catch(() => {
            editors = null;
        });

        const shown = (id) => {
            const element = document.getElementById(id);
            const tab = element ? element.closest('joomla-tab-element') : null;

            return !tab || tab.hasAttribute('active');
        };

        const activate = () => {
            if (!editors) {
                return;
            }

            const ids = Object.keys(editors.instances).filter((id) => id.startsWith(prefix));
            const id = ids.find(shown) || ids[0];

            if (id) {
                editors.setActive(id);
            }
        };

        const onButton = (event) => {
            if (event.target.closest('[data-joomla-editor-button-action]')) {
                activate();
            }
        };

        panel.addEventListener('pointerdown', onButton, true);
        panel.addEventListener('focusin', onButton);

        const filter = () => {
            const words = search ? search.value.trim().toLowerCase() : '';

            panel.querySelectorAll('[data-variable-search]').forEach((variable) => {
                variable.hidden = words !== '' && !variable.getAttribute('data-variable-search').includes(words);
            });

            panel.querySelectorAll('.alfa-section-variables-groups > section').forEach((group) => {
                const variables = group.querySelectorAll('[data-variable-search]');
                group.hidden = words !== '' && variables.length > 0 && Array.from(variables).every((variable) => variable.hidden);
            });
        };

        if (search) {
            search.addEventListener('input', filter);
        }

        if (!form) {
            return;
        }

        let timer = 0;

        // A refresh that fails (refused: the page outlived the session, a right taken away) says why in the panel, under
        // what it showed, which it keeps with the count; the next answered refresh takes the sentence away.
        const failed = (message) => {
            Alfa.refusal.show(panel, message || Joomla.Text._('COM_ALFA_PAGESECTION_VARIABLES_REFRESH_FAILED'));
        };

        const refresh = () => {
            const data = new FormData();
            const id = form.querySelector('[name="jform[id]"]');

            data.append(panel.getAttribute('data-token'), '1');
            data.append('id', id ? id.value : '0');

            WATCHED.forEach((name) => {
                form.querySelectorAll('[name="' + name + '"]').forEach((input) => {
                    if (input.tagName === 'SELECT') {
                        Array.from(input.selectedOptions).forEach((option) => data.append(name, option.value));
                    } else if (input.type !== 'radio' || input.checked) {
                        data.append(name, input.value);
                    }
                });
            });

            // The section's text in each language as its editor holds it now, for the checks of the methods it names.
            if (editors) {
                Object.keys(editors.instances).filter((editorId) => editorId.startsWith(prefix)).forEach((editorId) => {
                    const textarea = document.getElementById(editorId);

                    if (textarea && textarea.name) {
                        data.append(textarea.name, editors.instances[editorId].getValue());
                    }
                });
            }

            fetch(panel.getAttribute('data-refresh'), { method: 'POST', body: data, credentials: 'same-origin' })
                .then((response) => response.json())
                .then((answer) => {
                    if (!answer || !answer.success || !answer.data) {
                        failed(answer && answer.message);

                        return;
                    }

                    Alfa.refusal.clear(panel);

                    const fields = panel.querySelector('[data-section-fields]');
                    const reach = document.querySelector('[data-section-reach]');
                    const checks = document.querySelector('[data-section-checks]');

                    if (fields) {
                        fields.innerHTML = answer.data.fields;
                    }

                    if (reach) {
                        reach.innerHTML = answer.data.reach;
                    }

                    if (checks) {
                        checks.innerHTML = answer.data.checks;
                    }

                    filter();
                })
                .catch(() => failed(''));
        };

        form.addEventListener('change', (event) => {
            if (event.target && WATCHED.includes(event.target.name)) {
                clearTimeout(timer);
                timer = setTimeout(refresh, 300);
            }
        });
    });
})();

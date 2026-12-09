/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The Variables panel (the layout pagesection.variables): beside a page section's editor (data-section-variables
 * "section"), and beside the editor of each row of a product's Sections tab (data-section-variables "product"). Its
 * buttons carry Joomla's editor actions (insert, modal), which Joomla's editor script runs on the active editor; this
 * script only:
 *   - makes the panel's editor the active one as a button of a panel is pressed or reached by the keyboard: the one
 *     whose language tab is shown, among the panel's editors. A section's are the editors whose id starts with the
 *     panel's data-editor; a product row's are the editors inside the panel's own row, whatever their ids became when
 *     the row was added with + and wherever the row was dragged, so each row's panel puts into its own row;
 *   - hides the variables whose data-variable-search does not hold what the panel's search box holds, and a group
 *     left with none;
 *   - on a section's screen, asks the form's address (data-refresh) for the panel's fields, the reach count and the
 *     checks again when the section's categories, its subcategories switch, its excluded categories or its placement
 *     change, posting them with the text each of the section's editors holds then (under its textarea's name), and puts
 *     the markup it answers in [data-section-fields], [data-section-reach] and [data-section-checks];
 *   - on a product's form, asks the product panels' address for the fields again when the product's main category or
 *     its other categories change, and puts the markup it answers in every row's panel and in the panel of the template
 *     a new row is made from.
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

    const PANEL = '[data-section-variables]';
    const SECTION_WATCHED = ['jform[categories][]', 'jform[with_subcategories]', 'jform[excluded_categories][]', 'jform[placement]'];
    const PRODUCT_WATCHED = ['jform[categories][]', 'jform[id_category_default]'];

    let editors = null;

    import('editor-api').then((module) => {
        editors = module.JoomlaEditor;
    }).catch(() => {
        editors = null;
    });

    // Whether an editor's language tab is the one shown (an editor outside language tabs always is).
    const shown = (id) => {
        const element = document.getElementById(id);
        const tab = element ? element.closest('joomla-tab-element') : null;

        return !tab || tab.hasAttribute('active');
    };

    // A panel's editors: those of its own row on a product's form, those of the section's editor field on its screen.
    const editorsOf = (panel) => {
        if (!editors) {
            return [];
        }

        const row = panel.closest('.subform-repeatable-group');
        const prefix = panel.getAttribute('data-editor') + '_';

        return Object.keys(editors.instances).filter((id) => {
            const element = document.getElementById(id);

            return row ? Boolean(element) && row.contains(element) : id.startsWith(prefix);
        });
    };

    const activate = (panel) => {
        const ids = editorsOf(panel);
        const id = ids.find(shown) || ids[0];

        if (id) {
            editors.setActive(id);
        }
    };

    const onButton = (event) => {
        const button = event.target.closest ? event.target.closest('[data-joomla-editor-button-action]') : null;
        const panel = button ? button.closest(PANEL) : null;

        if (panel) {
            activate(panel);
        }
    };

    // Before Joomla's editor script runs the button's action on the active editor (on click).
    document.addEventListener('pointerdown', onButton, true);
    document.addEventListener('focusin', onButton);

    const filter = (panel) => {
        const search = panel.querySelector('[data-variables-search]');
        const words = search ? search.value.trim().toLowerCase() : '';

        panel.querySelectorAll('[data-variable-search]').forEach((variable) => {
            variable.hidden = words !== '' && !variable.getAttribute('data-variable-search').includes(words);
        });

        panel.querySelectorAll('.alfa-section-variables-groups > section').forEach((group) => {
            const variables = group.querySelectorAll('[data-variable-search]');
            group.hidden = words !== '' && variables.length > 0 && Array.from(variables).every((variable) => variable.hidden);
        });
    };

    document.addEventListener('input', (event) => {
        const panel = event.target.matches && event.target.matches('[data-variables-search]') ? event.target.closest(PANEL) : null;

        if (panel) {
            filter(panel);
        }
    });

    // The values of the watched inputs of a form, posted as the form would post them.
    const append = (data, form, names) => {
        names.forEach((name) => {
            form.querySelectorAll('[name="' + name + '"]').forEach((input) => {
                if (input.tagName === 'SELECT') {
                    Array.from(input.selectedOptions).forEach((option) => data.append(name, option.value));
                } else if (input.type !== 'radio' || input.checked) {
                    data.append(name, input.value);
                }
            });
        });
    };

    // A refresh that fails (refused: the page outlived the session, a right taken away) says why in the panel, under
    // what it showed, which it keeps; the next answered refresh takes the sentence away.
    const failed = (panel, message, key) => {
        Alfa.refusal.show(panel, message || Joomla.Text._(key));
    };

    // A section's screen: one panel, its fields, the reach and the checks.
    const watchSection = (panel, form) => {
        let timer = 0;

        const refresh = () => {
            const data = new FormData();
            const id = form.querySelector('[name="jform[id]"]');

            data.append(panel.getAttribute('data-token'), '1');
            data.append('id', id ? id.value : '0');
            append(data, form, SECTION_WATCHED);

            // The section's text in each language as its editor holds it now, for the checks of the methods it names.
            editorsOf(panel).forEach((editorId) => {
                const textarea = document.getElementById(editorId);

                if (textarea && textarea.name) {
                    data.append(textarea.name, editors.instances[editorId].getValue());
                }
            });

            fetch(panel.getAttribute('data-refresh'), { method: 'POST', body: data, credentials: 'same-origin' })
                .then((response) => response.json())
                .then((answer) => {
                    if (!answer || !answer.success || !answer.data) {
                        failed(panel, answer && answer.message, 'COM_ALFA_PAGESECTION_VARIABLES_REFRESH_FAILED');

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

                    filter(panel);
                })
                .catch(() => failed(panel, '', 'COM_ALFA_PAGESECTION_VARIABLES_REFRESH_FAILED'));
        };

        form.addEventListener('change', (event) => {
            if (event.target && SECTION_WATCHED.includes(event.target.name)) {
                clearTimeout(timer);
                timer = setTimeout(refresh, 300);
            }
        });
    };

    // A product's form: the panels of its rows, those of the rows a + adds (from the template) among them.
    const watchProduct = (form) => {
        let timer = 0;

        const panels = () => {
            const found = Array.from(form.querySelectorAll('[data-section-variables="product"]'));

            form.querySelectorAll('template').forEach((template) => {
                found.push(...template.content.querySelectorAll('[data-section-variables="product"]'));
            });

            return found;
        };

        const refresh = () => {
            const all = panels();

            if (all.length === 0) {
                return;
            }

            const data = new FormData();

            data.append(all[0].getAttribute('data-token'), '1');
            append(data, form, PRODUCT_WATCHED);

            fetch(all[0].getAttribute('data-refresh'), { method: 'POST', body: data, credentials: 'same-origin' })
                .then((response) => response.json())
                .then((answer) => {
                    const current = panels();

                    if (!answer || !answer.success || !answer.data) {
                        current.forEach((panel) => failed(panel, answer && answer.message, 'COM_ALFA_ITEM_SECTION_VARIABLES_REFRESH_FAILED'));

                        return;
                    }

                    current.forEach((panel) => {
                        Alfa.refusal.clear(panel);

                        const fields = panel.querySelector('[data-section-fields]');

                        if (fields) {
                            fields.innerHTML = answer.data.fields;
                        }

                        filter(panel);
                    });
                })
                .catch(() => panels().forEach((panel) => failed(panel, '', 'COM_ALFA_ITEM_SECTION_VARIABLES_REFRESH_FAILED')));
        };

        form.addEventListener('change', (event) => {
            if (event.target && PRODUCT_WATCHED.includes(event.target.name)) {
                clearTimeout(timer);
                timer = setTimeout(refresh, 300);
            }
        });
    };

    ready(() => {
        const section = document.querySelector('[data-section-variables="section"]');

        if (section && section.closest('form')) {
            watchSection(section, section.closest('form'));
        }

        const product = document.querySelector('[data-section-variables="product"]')
            || Array.from(document.querySelectorAll('template')).find((template) => template.content.querySelector('[data-section-variables="product"]'));

        if (product && product.closest('form')) {
            watchProduct(product.closest('form'));
        }
    });
})();

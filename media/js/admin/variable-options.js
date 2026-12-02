/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The choices of a variable in an editor button's modal (the categories modal: how many products, the order, featured
 * only, the link), written into the variable every name of the modal puts in the text. A choice is an input marked
 * data-variable-option="<option>"; a name is an element with data-variable-base="<variable and its number>", whose
 * data-html, the text Joomla's modal-content-select script puts in the editor, is kept as {<base> <option>=<value>...}.
 * A choice left empty, or at its data-default, adds nothing; an unticked box adds its data-off value when it has one.
 * Nothing but the data-html of the names is changed.
 */
(() => {
    'use strict';

    const options = (box) => {
        const parts = [];

        box.querySelectorAll('[data-variable-option]').forEach((input) => {
            let value;

            if (input.type === 'checkbox') {
                value = input.checked ? input.value : (input.getAttribute('data-off') || '');
            } else {
                value = String(input.value || '').trim();
            }

            if (value !== '' && value !== input.getAttribute('data-default')) {
                parts.push(input.getAttribute('data-variable-option') + '=' + value);
            }
        });

        return parts;
    };

    const update = (box) => {
        const parts = options(box);

        document.querySelectorAll('[data-variable-base]').forEach((name) => {
            const base = name.getAttribute('data-variable-base');

            name.setAttribute('data-html', '{' + base + (parts.length ? ' ' + parts.join(' ') : '') + '}');
        });
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-variable-options]').forEach((box) => {
            box.addEventListener('change', () => update(box));
            box.addEventListener('input', () => update(box));
            update(box);
        });
    });
})();

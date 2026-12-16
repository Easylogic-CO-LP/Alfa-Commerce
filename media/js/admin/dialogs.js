/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Alfa Commerce - the administrator's own popup, in place of the browser's confirm(), alert() and prompt() and of
 * Joomla's plain one: every toolbar Delete asks in it too (delete-button.js). Joomla's dialog element (its header names
 * the question, once: the body never repeats it), the warning mark beside the words, then under a line Cancel on the
 * left and the action, red, on the right. Built of Bootstrap's own classes, so it looks the same wherever Joomla places
 * the dialog in the page.
 *
 *   Alfa.confirm(message, options) -> Promise<boolean>        true when the action is chosen
 *   Alfa.alert(message, options)   -> Promise<void>           one button, Close, in Cancel's place
 *   Alfa.prompt(message, options)  -> Promise<string|null>    the value typed, null when cancelled; with fields,
 *                                     Promise<object|null>    each field's value by its key
 *
 * message: a text, or a list of texts (one paragraph each). options:
 *   title    the header (else "Please confirm", or "Please note" for an alert); the message says only what follows;
 *   confirm  the action's label (else "Continue"); icon, its icon class (none by default);
 *   list     texts listed under the words; html: true when message is markup the caller escaped;
 *   width    the popup's width (else 600px), for a message that is a list of records;
 *   value, type   a prompt's starting value and input type;
 *   fields   a prompt's boxes when it asks more than one thing, each {key, label}, labelled above its box, all of the
 *            prompt's type: [{key: '1', label: 'Default location'}, {key: '2', label: 'Store A'}] answers
 *            {1: '10', 2: ''} (a box left empty answers '').
 *            A number box the browser cannot read (5,5 where it reads 5.5) is refused where it stands: the popup stays
 *            open and names the box, "Not a number: Store A", since the browser answers such a box as empty and the
 *            caller would take it for one left empty.
 *
 * An inline handler reaches it as any script does:
 *   onclick="Alfa.confirm('...').then(function (yes) { if (yes) { ... } }); return false;"
 */
(function () {
    'use strict';

    const text = (key, fallback) => (window.Joomla && Joomla.Text ? Joomla.Text._(key, fallback) : fallback);

    // Joomla's dialog element, defined by its module (joomla.dialog) once that has run.
    const dialogElement = () => {
        const defined = customElements.get('joomla-dialog');

        return defined
            ? Promise.resolve(defined)
            : customElements.whenDefined('joomla-dialog').then(() => customElements.get('joomla-dialog'));
    };

    const node = (tag, className, words) => {
        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (words !== undefined) {
            element.textContent = words;
        }

        return element;
    };

    // Joomla's dialog reads its header as markup: the header is words here, so they are escaped.
    const escaped = (words) => node('span', '', String(words)).innerHTML;

    const open = (kind, message, options) => dialogElement().then((Dialog) => new Promise((resolve) => {
        const title = escaped(options.title || (kind === 'alert'
            ? text('COM_ALFA_DIALOG_ALERT_TITLE', 'Please note')
            : text('COM_ALFA_DIALOG_CONFIRM_TITLE', 'Please confirm')));
        const content = node('div');
        const body = node('div', 'p-4');
        const row = node('div', 'd-flex align-items-start gap-3');
        const mark = node('div', 'text-danger');
        const markIcon = node('span', 'icon-warning');
        const words = node('div', 'flex-grow-1');
        const paragraphs = [].concat(message).filter((part) => part !== null && part !== undefined && part !== '');
        const list = Array.isArray(options.list) ? options.list : [];

        mark.style.fontSize = '2.5rem';
        mark.style.lineHeight = '1';
        // A long text or list scrolls inside the popup instead of growing it past the screen.
        words.style.minWidth = '0';
        words.style.overflowWrap = 'anywhere';
        markIcon.setAttribute('aria-hidden', 'true');
        mark.appendChild(markIcon);

        paragraphs.forEach((part, index) => {
            // Markup brings its own paragraphs and lists; a text keeps its line breaks.
            const paragraph = node(options.html ? 'div' : 'p', index === paragraphs.length - 1 && list.length === 0 && kind !== 'prompt' ? 'mb-0' : 'mb-2');

            paragraph.style.maxBlockSize = '60vh';
            paragraph.style.overflow = 'auto';

            if (options.html) {
                paragraph.innerHTML = String(part);
            } else {
                paragraph.style.whiteSpace = 'pre-line';
                paragraph.textContent = String(part);
            }

            words.appendChild(paragraph);
        });

        if (list.length > 0) {
            const items = node('ul', 'mb-0');

            items.style.maxBlockSize = '40vh';
            items.style.overflow = 'auto';

            list.forEach((entry) => items.appendChild(node('li', '', String(entry))));
            words.appendChild(items);
        }

        let input = null;
        const boxes = [];

        if (kind === 'prompt') {
            const fields = Array.isArray(options.fields) && options.fields.length > 0 ? options.fields : [null];

            fields.forEach((field, index) => {
                const box = node('input', 'form-control');

                box.type = options.type || 'text';

                if (field) {
                    const label = node('label', 'form-label mb-1' + (index > 0 ? ' mt-2' : ''), String(field.label));

                    box.id = 'alfa-prompt-' + Date.now() + '-' + index;
                    label.htmlFor = box.id;
                    words.appendChild(label);
                } else {
                    box.value = options.value === undefined || options.value === null ? '' : String(options.value);
                }

                words.appendChild(box);
                boxes.push([field ? String(field.key) : null, box, field ? String(field.label) : '']);
                box.addEventListener('input', () => box.classList.remove('is-invalid'));
            });

            input = boxes[0][1];
        }

        row.append(mark, words);
        body.appendChild(row);

        const footer = node('div', 'btn-toolbar p-3 border-top');
        const cancel = node('button', 'btn btn-outline-secondary', kind === 'alert' ? text('JCLOSE', 'Close') : text('JCANCEL', 'Cancel'));
        let go = null;

        cancel.type = 'button';
        footer.appendChild(cancel);

        if (kind !== 'alert') {
            go = node('button', 'btn btn-danger ms-auto');
            go.type = 'button';

            if (options.icon) {
                const icon = node('span', options.icon);

                icon.setAttribute('aria-hidden', 'true');
                go.append(icon, ' ');
            }

            go.append(options.confirm || text('COM_ALFA_DIALOG_CONFIRM_GO', 'Continue'));
            footer.appendChild(go);
        }

        content.append(body, footer);

        // The dialog puts its content back where it found it when it closes: a holder of its own, removed after.
        const holder = node('div');

        holder.hidden = true;
        holder.appendChild(content);
        document.body.appendChild(holder);

        const dialog = new Dialog();
        let answer = kind === 'confirm' ? false : null;

        dialog.popupType = 'inline';
        dialog.textHeader = title;
        dialog.popupContent = content;
        dialog.width = options.width || '600px';
        dialog.height = 'fit-content';
        dialog.classList.add('alfa-dialog');

        cancel.addEventListener('click', () => dialog.close());

        // The number boxes the browser could not read, named under the boxes; the popup stays open.
        const refusal = node('div', 'alert alert-danger mt-3 mb-0');

        refusal.setAttribute('role', 'alert');
        refusal.hidden = true;

        if (kind === 'prompt') {
            words.appendChild(refusal);
        }

        const unreadable = () => {
            const bad = boxes.filter(([, box]) => box.type === 'number' && box.validity && box.validity.badInput);

            boxes.forEach(([, box]) => box.classList.toggle('is-invalid', bad.some(([, other]) => other === box)));
            refusal.hidden = bad.length === 0;

            if (bad.length === 0) {
                return false;
            }

            const named = bad.map(([, , label]) => label).filter((label) => label !== '');

            refusal.textContent = named.length > 0
                ? text('COM_ALFA_DIALOG_PROMPT_NOT_NUMBER', 'Not a number: %s. Write it with digits and a point, for example 5 or 5.5.').replace('%s', named.join(', '))
                : text('COM_ALFA_DIALOG_PROMPT_NOT_NUMBER_ONE', 'Not a number. Write it with digits and a point, for example 5 or 5.5.');
            bad[0][1].focus();

            return true;
        };

        if (go) {
            go.addEventListener('click', () => {
                if (kind === 'prompt' && unreadable()) {
                    return;
                }

                answer = kind !== 'prompt' ? true
                    : (boxes[0][0] === null ? input.value : Object.fromEntries(boxes.map(([key, box]) => [key, box.value])));
                dialog.close();
            });
        }

        boxes.forEach(([, box]) => box.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                go.click();
            }
        }));

        dialog.addEventListener('joomla-dialog:close', () => {
            dialog.destroy();
            holder.remove();
            resolve(kind === 'alert' ? undefined : answer);
        });

        dialog.show();

        if (input) {
            input.focus();
            input.select();
        }
    }));

    window.Alfa = window.Alfa || {};
    window.Alfa.confirm = (message, options) => open('confirm', message, options || {});
    window.Alfa.alert = (message, options) => open('alert', message, options || {});
    window.Alfa.prompt = (message, options) => open('prompt', message, options || {});
})();

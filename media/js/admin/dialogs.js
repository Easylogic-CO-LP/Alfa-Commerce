/**
 * Alfa Commerce - the administrator's own popup, in place of the browser's confirm(), alert() and prompt(): the
 * layout and buttons of the form fields list's Delete popup. Joomla's dialog element (its header names the question),
 * the warning mark beside the title and the words, then under a line Cancel on the left and the action, red, on the
 * right. Built of Bootstrap's own classes, so it looks the same wherever Joomla places the dialog in the page.
 *
 *   Alfa.confirm(message, options) -> Promise<boolean>        true when the action is chosen
 *   Alfa.alert(message, options)   -> Promise<void>           one button, Close, in Cancel's place
 *   Alfa.prompt(message, options)  -> Promise<string|null>    the value typed, null when cancelled
 *
 * message: a text, or a list of texts (one paragraph each). options:
 *   title    the header and the title beside the mark (else "Please confirm", or "Please note" for an alert);
 *   confirm  the action's label (else "Continue"); icon, its icon class (none by default);
 *   list     texts listed under the words; html: true when message is markup the caller escaped;
 *   value, type   a prompt's starting value and input type.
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

    const open = (kind, message, options) => dialogElement().then((Dialog) => new Promise((resolve) => {
        const title = options.title || (kind === 'alert'
            ? text('COM_ALFA_DIALOG_ALERT_TITLE', 'Please note')
            : text('COM_ALFA_DIALOG_CONFIRM_TITLE', 'Please confirm'));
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
        words.appendChild(node('h4', 'text-danger mb-2', title));

        paragraphs.forEach((part, index) => {
            const paragraph = node('p', index === paragraphs.length - 1 && list.length === 0 && kind !== 'prompt' ? 'mb-0' : 'mb-2');

            paragraph.style.whiteSpace = 'pre-line';
            paragraph.style.maxBlockSize = '60vh';
            paragraph.style.overflow = 'auto';

            if (options.html) {
                paragraph.innerHTML = String(part);
            } else {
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

        if (kind === 'prompt') {
            input = node('input', 'form-control');
            input.type = options.type || 'text';
            input.value = options.value === undefined || options.value === null ? '' : String(options.value);
            words.appendChild(input);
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
        dialog.width = '600px';
        dialog.height = 'fit-content';
        dialog.classList.add('alfa-dialog');

        cancel.addEventListener('click', () => dialog.close());

        if (go) {
            go.addEventListener('click', () => {
                answer = kind === 'prompt' ? input.value : true;
                dialog.close();
            });
        }

        if (input) {
            input.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    go.click();
                }
            });
        }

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

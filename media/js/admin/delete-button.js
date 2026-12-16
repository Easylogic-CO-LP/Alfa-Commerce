/**
 * Alfa Commerce - a toolbar's Delete (Toolbar\DeleteButton): the press opens the administrator's own popup (Alfa.confirm,
 * dialogs.js) and only its red button posts the task, as Joomla's toolbar posts one.
 *
 * The button holds what the popup says, as JSON in data-alfa-delete:
 *   task      the task the red button posts
 *   title     the question
 *   says      what goes with them or stays, and that it cannot be undone: a paragraph each
 *   count     "Selected: %d", for the ticked rows of a list; empty for a window's one record
 *   confirm   the red button's word
 *
 * A button with a check asks that address about the ticked rows first, and its answer is the popup: {title, html,
 * confirm, deletable}. Only the rows it names in deletable are posted, the others lose their tick; when it names none,
 * the popup has no red button. When it refuses or does not answer, the popup says so under the button's own title, and
 * nothing is deleted.
 *   check       the address
 *   unanswered  what is said when it does not answer
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
(() => {
    'use strict';

    const BUTTON = 'button[data-alfa-delete]';

    // The red button's icon: the bin. A cross beside Cancel would read as a way to close the popup.
    const ICON = 'icon-trash';

    // How long the check may take before the press is given up, in milliseconds.
    const CHECK_WAITS = 30000;

    // The popup of a check lists records: it is wider than one that says a sentence.
    const CHECK_WIDTH = '720px';

    // The form the toolbar posts. Its boxchecked is Joomla's own count of the ticked rows, the one that enables the
    // button.
    const form = () => document.getElementById('adminForm');

    const ticked = () => Array.from(form().querySelectorAll('input[name="cid[]"]:checked'));

    const ask = (popup) => Alfa.confirm(
        (popup.count ? [popup.count.replace('%d', form().boxchecked.value)] : []).concat(popup.says),
        { title: popup.title, confirm: popup.confirm, icon: ICON },
    ).then((yes) => {
        if (yes) {
            Joomla.submitbutton(popup.task);
        }
    });

    const answerOf = (popup) => {
        const asked = new URLSearchParams();

        asked.set(Joomla.getOptions('csrf.token', ''), '1');
        ticked().forEach((box) => asked.append('cid[]', box.value));

        return fetch(popup.check, { method: 'POST', body: asked, signal: AbortSignal.timeout(CHECK_WAITS) })
            .then(Alfa.refusal.read)
            .catch(() => ({ success: false, message: popup.unanswered }));
    };

    const askChecked = (popup, answer) => {
        if (answer.success === false) {
            return Alfa.alert(answer.message, { title: popup.title });
        }

        const { title, html, confirm, deletable } = answer.data;

        if (deletable.length === 0) {
            return Alfa.alert(html, { title, html: true, width: CHECK_WIDTH });
        }

        return Alfa.confirm(html, { title, confirm, icon: ICON, html: true, width: CHECK_WIDTH }).then((yes) => {
            if (yes) {
                ticked().forEach((box) => {
                    box.checked = deletable.includes(Number(box.value));
                });
                form().boxchecked.value = String(deletable.length);
                Joomla.submitbutton(popup.task);
            }
        });
    };

    document.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest(BUTTON) : null;

        // Joomla's toolbar marks a button that waits for a tick by this class alone.
        if (!button || button.classList.contains('disabled')) {
            return;
        }

        event.preventDefault();

        const popup = JSON.parse(button.dataset.alfaDelete);

        if (!popup.check) {
            ask(popup);

            return;
        }

        // One popup for one press: a second while the server answers does nothing.
        button.disabled = true;
        answerOf(popup).then((answer) => {
            button.disabled = false;

            return askChecked(popup, answer);
        });
    });
})();

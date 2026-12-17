/**
 * Alfa Admin: a field's "New value" window, and the field's values drawn again where they are picked.
 *
 * The button (layout itemfield.newvalue) opens the field's own form in Joomla's dialog, on the field's modal layout,
 * through Joomla's dialog-autocreate script, as Joomla's own screens open a record in a modal. This script does what
 * Joomla leaves to the screen that opened it, as Joomla's menu item screen does for its modules:
 *
 *   on open    it notes the field's values as its place shows them and the ones ticked, and waits for the window's
 *              message: saved or closed (the end page, Joomla's modal-content-select), the window closes;
 *   on close   if the window was closed with X or Esc while the field's form was open, the field is checked in (the
 *              button's data-value-checkin, as Joomla's modals do); then the place's values are asked for again (the
 *              button's data-value-refresh, JSON {html}) and drawn in place: the label and the value pills, the button
 *              kept, so the focus the dialog gives back stays on it. A value ticked before stays ticked, a value the
 *              place did not show before is ticked; a value shown ticked and not to be changed (already offered) is
 *              drawn as the shop draws it. The values come in the shop's order, unless the person dragged this
 *              field's values (SortableJS's own update event): their order is kept and the new values follow. A field
 *              that has left the place is taken away, and one that can no longer take a new value there is drawn as
 *              the shop draws it. A change event from the place lets the popup judge its own button again.
 *
 * A refused answer is said in the place (Alfa.refusal). The rule of the values (merge()) is Alfa.fieldValues.merge, so
 * it is read once, here.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
(() => {
    'use strict';

    const DIALOG = 'alfa-dialog-field-values';
    const PLACE = '[data-value-field]';
    const BUTTON = '[data-field-new-value]';

    /**
     * A field's values after its window: which, in what order, which ticked.
     *
     * @param {{order: string[], ticked: string[], moved: boolean}} before The values the place showed, in its order,
     *        the ones ticked that could be changed, and whether the person dragged them.
     * @param {{order: string[], enabled: string[]}} after The values given back, in the shop's order, and the ones
     *        that can be ticked.
     *
     * @return {{order: string[], ticked: string[]}}
     */
    const merge = (before, after) => {
        const given = new Set(after.order);
        const shown = new Set(before.order);
        const order = before.moved
            ? before.order.filter((id) => given.has(id)).concat(after.order.filter((id) => !shown.has(id)))
            : after.order.slice();
        const enabled = new Set(after.enabled);
        const ticked = new Set(before.ticked);

        return { order, ticked: order.filter((id) => enabled.has(id) && (ticked.has(id) || !shown.has(id))) };
    };

    window.Alfa = window.Alfa || {};
    window.Alfa.fieldValues = { merge };

    if (typeof document === 'undefined' || typeof document.addEventListener !== 'function') {
        return;
    }

    const boxesOf = (place) => Array.from(place.querySelectorAll('input[type="checkbox"]'));

    // The place's values were dragged: SortableJS's own update event, from the place it was made on.
    document.addEventListener('update', (event) => {
        if (event.target instanceof Element && event.target.matches(PLACE)) {
            event.target.dataset.valuesMoved = '1';
        }
    });

    /**
     * The place drawn again from the answer's html.
     *
     * @param {Element} place The field's place.
     * @param {Element} button Its "New value" button.
     * @param {Object} before What merge() is given of the place before the window.
     * @param {string} html The answer's html.
     */
    const draw = (place, button, before, html) => {
        const page = document.createElement('template');
        page.innerHTML = html;
        const fresh = page.content.querySelector(PLACE + '[data-value-field="' + CSS.escape(place.dataset.valueField) + '"]');
        const around = place.parentElement;

        if (!fresh) {
            place.remove();
            around?.dispatchEvent(new Event('change', { bubbles: true }));

            return;
        }

        if (!fresh.querySelector(BUTTON)) {
            place.replaceWith(fresh);
            fresh.dispatchEvent(new Event('change', { bubbles: true }));

            return;
        }

        const boxes = new Map(boxesOf(fresh).map((box) => [box.value, box]));
        const values = merge(before, {
            order: Array.from(boxes.keys()),
            enabled: Array.from(boxes.values()).filter((box) => !box.disabled).map((box) => box.value),
        });

        values.ticked.forEach((id) => {
            boxes.get(id).checked = true;
        });

        const pills = values.order.map((id) => boxes.get(id).closest('.value-pill'));
        const others = Array.from(fresh.children).filter((child) => !pills.includes(child) && !child.matches(BUTTON));

        Array.from(place.children).forEach((child) => {
            if (child !== button) {
                child.remove();
            }
        });

        button.before(...others, ...pills);
        place.dispatchEvent(new Event('change', { bubbles: true }));
    };

    /**
     * After the window: the field checked in when the window left it held, then its place drawn again.
     *
     * @param {Element} button The "New value" button.
     * @param {Object} before What merge() is given of the place before the window.
     * @param {boolean} held Whether the field's form was open when the window closed.
     */
    const closed = async (button, before, held) => {
        const place = button.closest(PLACE);
        const headers = { 'X-CSRF-Token': Joomla.getOptions('csrf.token', ''), 'X-Requested-With': 'XMLHttpRequest' };

        if (held) {
            await fetch(button.dataset.valueCheckin, { method: 'POST', headers }).catch(() => null);
        }

        const answer = await fetch(button.dataset.valueRefresh, { method: 'POST', headers })
            .then(Alfa.refusal.read)
            .catch(() => ({ success: false, message: Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE') }));

        if (!place) {
            return;
        }

        if (answer.success === false || typeof answer.data?.html !== 'string') {
            Alfa.refusal.show(place, answer.message);

            return;
        }

        draw(place, button, before, answer.data.html);
    };

    document.addEventListener('joomla-dialog:open', ({ target: dialog }) => {
        const button = dialog.JoomlaDialogTrigger;
        const place = button?.closest(PLACE);

        if (!dialog.classList.contains(DIALOG) || !place) {
            return;
        }

        const boxes = boxesOf(place);
        const before = {
            order: boxes.map((box) => box.value),
            ticked: boxes.filter((box) => box.checked && !box.disabled).map((box) => box.value),
            moved: place.dataset.valuesMoved === '1',
        };
        const frame = dialog.getBodyContent();
        let held = false;

        // The field's form drawn in the window: the field is the person's until Save or Close checks it in. A refused
        // window (the field held by someone else) never draws it, and its lock is never released from here.
        const loaded = () => {
            try {
                held = held || Boolean(frame.contentDocument?.getElementById('itemfield-form'));
            } catch (error) {
                // A page of another origin in the window has nothing of the field's.
            }
        };

        const message = (event) => {
            if (event.origin !== window.location.origin || event.source !== frame.contentWindow) {
                return;
            }

            if (event.data?.messageType === 'joomla:content-select' && event.data.contentType === 'com_alfa.itemfield') {
                held = false;
                dialog.close();
            }
        };

        frame.addEventListener('load', loaded);
        window.addEventListener('message', message);

        dialog.addEventListener('joomla-dialog:close', () => {
            frame.removeEventListener('load', loaded);
            window.removeEventListener('message', message);
            closed(button, before, held);
        }, { once: true });
    });
})();

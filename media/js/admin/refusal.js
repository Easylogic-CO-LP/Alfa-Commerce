/**
 * Alfa Admin: an endpoint's refusal, read and shown where the person acted.
 *
 * Every JSON endpoint of the administrator refuses in one way (JsonRefusalTrait): status 403 (405 for a link where only
 * a POST may ask) with Joomla's JSON error and a plain sentence, such as "The security token did not match" once the
 * page has outlived the session. A script reads the answer whatever its status and shows that sentence beside what
 * was pressed or typed in: never in the browser's alert(), never only in the console, never at the top of a page the
 * person is not looking at.
 *
 *   fetch(url, init)
 *       .then(Alfa.refusal.read)                            the answer's JSON, whatever the status
 *       .then((answer) => {
 *           if (answer.success === false) {
 *               Alfa.refusal.show(cell, answer.message);    the sentence under the cell, in place of an older one
 *               return;
 *           }
 *
 *           Alfa.refusal.clear(cell);                       an answered request takes the sentence away
 *       });
 *
 * An answer that is not JSON at all (a PHP error page, the login page after the session ended) is read as a refusal
 * that says COM_ALFA_ANSWER_UNREADABLE, the words every Alfa administrator page has (the dispatcher registers them).
 *
 * Joomla's fancy select that searches as staff type (joomla-field-fancy-select remote-search, marked data-alfa-search)
 * asks through Joomla.request and says nothing when the answer is refused: the list simply stays empty. Its own
 * request is read when it ends (no second request is made), and a refusal's sentence shows under the field until a
 * search is answered. A field added later (a new subform row) is read from its first search on.
 *
 * Loading it: add "com_alfa.admin.refusal" to a script's dependencies in media/com_alfa/joomla.asset.json, or use it
 * from a layout: $wa->useScript('com_alfa.admin.refusal').
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
(() => {
    'use strict';

    const NOTE = 'data-alfa-refusal';
    const SEARCH = 'joomla-field-fancy-select[data-alfa-search]';

    // The answer of a request whose answer could not be read.
    const unreadable = () => ({ success: false, message: Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), data: null });

    /**
     * The answer's JSON whatever the status. A refused answer (status 403 or 405) is Joomla's JSON error with
     * success false and the sentence; any other answer that is not ok and carries no success false is made one, with
     * its own message when it has one.
     *
     * @param {Response} response The fetch() response.
     *
     * @return {Promise<Object>}
     */
    const read = (response) => response.json().then((answer) => {
        if (answer === null || typeof answer !== 'object') {
            return unreadable();
        }

        if (!response.ok && answer.success !== false) {
            return { success: false, message: answer.message || unreadable().message, data: null };
        }

        return answer;
    }, unreadable);

    // The place's own note, if it has one.
    const noteOf = (place) => Array.from(place.children).find((child) => child.hasAttribute(NOTE)) || null;

    /**
     * The sentence under what the person acted on, the last child of the place given; one note per place, the latest
     * sentence in it.
     *
     * @param {Element} place The cell, row, panel or field the request was made for.
     * @param {string} message The refusal's sentence.
     */
    const show = (place, message) => {
        if (!place) {
            return;
        }

        let note = noteOf(place);

        if (!note) {
            note = document.createElement('div');
            note.className = 'form-text text-danger';
            note.setAttribute('role', 'alert');
            note.setAttribute(NOTE, '');
            place.append(note);
        }

        note.textContent = message || unreadable().message;
    };

    /**
     * The place's note taken away: its request was answered.
     *
     * @param {Element} place The place given to show().
     */
    const clear = (place) => {
        const note = place ? noteOf(place) : null;

        if (note) {
            note.remove();
        }
    };

    /**
     * A fancy select's own search read when it ends: the sentence of a refusal under the field, taken away by the
     * next answered search. A search a newer one replaced (aborted, status 0) says nothing.
     *
     * @param {Element} field The joomla-field-fancy-select.
     */
    const watch = (field) => {
        if (field.alfaRefusalWatched) {
            return;
        }

        field.alfaRefusalWatched = true;

        field.requestLookup = function requestLookup() {
            window.customElements.get('joomla-field-fancy-select').prototype.requestLookup.call(this);

            const request = this.activeXHR;

            if (!request) {
                return;
            }

            request.addEventListener('loadend', () => {
                if (request.status === 0) {
                    return;
                }

                if (request.status >= 200 && request.status < 300) {
                    clear(this);

                    return;
                }

                let answer = null;

                try {
                    answer = JSON.parse(request.responseText);
                } catch (error) {
                    answer = null;
                }

                show(this, (answer && answer.message) || unreadable().message);
            });
        };
    };

    // Read before the field's own listener schedules its search: the field's search event reaches the document first.
    document.addEventListener('search', (event) => {
        const field = event.target instanceof Element ? event.target.closest(SEARCH) : null;

        if (field) {
            watch(field);
        }
    }, true);

    window.Alfa = window.Alfa || {};
    window.Alfa.refusal = { read, show, clear };
})();

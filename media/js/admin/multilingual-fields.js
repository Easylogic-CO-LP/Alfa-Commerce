/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Alfa Commerce - the multilingual boxes of the administrator's forms (MultilingualText, MultilingualTextarea): a box
 * left empty in another language shows faintly what a visitor of that language reads in its place, the default
 * language's text, as the storefront shows it. The field writes it as the box's placeholder; this keeps it live while
 * the default language's box (data-ml-default) is typed in. A box that may show it carries data-ml-fallback, whose
 * value is the field's own hint, shown again while the default language's box is empty. Nothing is ever written into
 * the box: a save keeps it empty.
 */
(function () {
    'use strict';

    // The text as a placeholder shows it: on one line, at most 300 characters.
    const words = (text) => {
        const line = String(text).replace(/\s+/g, ' ').trim();

        return line.length > 300 ? line.slice(0, 297).trimEnd() + '...' : line;
    };

    document.addEventListener('input', (event) => {
        const box = event.target;

        if (!(box instanceof HTMLElement) || !box.matches('[data-ml-default]')) {
            return;
        }

        const group = box.closest('.ml-field-grid, .ml-field-stack');

        if (!group) {
            return;
        }

        const text = words(box.value);

        group.querySelectorAll('[data-ml-fallback]').forEach((other) => {
            other.placeholder = text !== '' ? text : other.getAttribute('data-ml-fallback');
        });
    });
})();

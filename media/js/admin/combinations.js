/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Combination Studio - independent iframe popup with its own save
 * (order-edit pattern, hardened):
 *
 *   open   lazy: the iframe src is set on first open per variant, so the
 *          item page carries ZERO studio markup until needed. A dirty guard
 *          blocks opening while the item form has unsaved changes; Studio
 *          saves are atomic against a clean parent by construction.
 *   save   the popup posts its own form (Apply stays in the dialog, Save
 *          closes it) and reports back via postMessage.
 *   reload DEFERRED: the parent re-renders through core
 *          FormController::reload only when the dialog closes after a save,
 *          never under an open Studio. Scroll position is restored after the
 *          round-trip via sessionStorage.
 *
 * Also runs inside the popup itself (shared asset): only the modal-shell
 * handlers find their elements there, so the file is context-safe.
 */
(() => {
    'use strict';

    if (window.alfaCombinationsInit) {
        return;
    }

    window.alfaCombinationsInit = true;

    // A refusal in either of the shapes Joomla answers one: JsonResponse of an exception the endpoint caught (success
    // false and its message), or the error page of a JSON request for one it did not, such as a 403 (error true, code,
    // message).
    const refused = (json) => !!json && (json.success === false || json.error === true);

    const modal = () => document.getElementById('combinationStudioModal');
    const frame = () => document.getElementById('combination-frame');
    const itemForm = () => document.getElementById('item-form');
    const modalApi = () => window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(modal()) : null;

    let modalOpen = false;
    let pendingReload = false;
    let studioDirty = false;
    let currentIndex = -1;

    const triggers = () => [...document.querySelectorAll('[data-studio-open]')];
    const itemId = () => new URLSearchParams(window.location.search).get('id') || '0';

    // THE ITEM FORM'S UNSAVED CHANGES: what the form would post now, against what it held when the page was drawn
    // and again when it had finished loading while nothing had been typed yet (an editor rewrites its text as it
    // starts). A value typed and typed back is no change, and a form never touched is never dirty. Left out:
    // Joomla's task, token and return fields, and the lazy popups' pickers, which live inside the form and post
    // nothing of the product. An editor is read through Joomla's editor registry when it has started, as its
    // textarea before that.
    const EDITOR_WRAP = '[class*="js-editor-"]';
    const SKIP_NAME = /^(task|return|boxchecked|[0-9a-f]{32})$/;
    const GRID_NAME = /^jform\[(combinations|deleted_combination_ids)\]/;
    let formBaseline = null;
    let formTouched = false;

    const editorValue = (textarea) => {
        const instance = window.Joomla && Joomla.editors && Joomla.editors.instances
            ? Joomla.editors.instances[textarea.id] : null;

        if (!instance || typeof instance.getValue !== 'function') {
            return textarea.value;
        }

        // An editor registered with Joomla may still be starting: its own reading throws until then.
        try {
            return String(instance.getValue());
        } catch (error) {
            return textarea.value;
        }
    };

    const formState = () => {
        const form = itemForm();
        const state = new Map();

        if (!form) {
            return state;
        }

        for (const element of form.elements) {
            const name = element.name || '';

            if (name === '' || element.disabled || SKIP_NAME.test(name) || element.closest('.joomla-modal')) {
                continue;
            }

            let values;

            if (element.type === 'checkbox' || element.type === 'radio') {
                if (!element.checked) {
                    continue;
                }

                values = [element.value];
            } else if (element.type === 'select-multiple') {
                values = [...element.selectedOptions].map((option) => option.value);
            } else if (element.type === 'file') {
                values = [String(element.files ? element.files.length : 0)];
            } else if (element.tagName === 'TEXTAREA' && element.closest(EDITOR_WRAP)) {
                values = [editorValue(element)];
            } else {
                values = [element.value];
            }

            state.set(name, (state.get(name) || []).concat(values));
        }

        return state;
    };

    const serialize = (state) => [...state].map(([name, values]) => name + '=' + values.join('\u0001')).join('\u0002');

    const takeBaseline = () => {
        formBaseline = formState();
    };

    const isItemFormDirty = () => formBaseline !== null && serialize(formState()) !== serialize(formBaseline);

    document.addEventListener('DOMContentLoaded', takeBaseline);

    window.addEventListener('load', () => {
        if (!formTouched) {
            takeBaseline();
        }
    });

    ['input', 'change'].forEach((type) => {
        document.addEventListener(type, (event) => {
            if (itemForm() && itemForm().contains(event.target)) {
                formTouched = true;
                event.target.dataset.touched = '1';
            }
        }, true);
    });
    // An editor starts after the page has loaded and rewrites its text as it does (a paragraph around a bare line,
    // its own spacing), so the baseline of its field is taken from the editor itself once it exists, unless that
    // field was typed into meanwhile: its rewriting never counts as a change. Polled, because an editor says
    // nothing when it is ready.
    const baselineEditors = () => {
        const form = itemForm();
        let waiting = false;
        if (!form || formBaseline === null) {
            return waiting;
        }
        for (const element of form.elements) {
            if (element.tagName !== 'TEXTAREA' || !element.closest(EDITOR_WRAP) || element.dataset.editorBaseline) {
                continue;
            }
            const instance = window.Joomla && Joomla.editors && Joomla.editors.instances
                ? Joomla.editors.instances[element.id] : null;
            if (!instance || typeof instance.getValue !== 'function') {
                waiting = true;
                continue;
            }
            let started;
            try {
                started = String(instance.getValue());
            } catch (error) {
                // Registered but still starting: asked again at the next poll.
                waiting = true;
                continue;
            }
            element.dataset.editorBaseline = '1';
            if (!element.dataset.touched && formBaseline.has(element.name)) {
                formBaseline.set(element.name, [started]);
            }
        }
        return waiting;
    };
    let editorPolls = 0;
    const editorPoll = window.setInterval(() => {
        if (!baselineEditors() || ++editorPolls > 60) {
            window.clearInterval(editorPoll);
        }
    }, 250);

    // THE NAME OF A CHANGED FIELD as the screen shows it, in the administrator's language, never the name it posts
    // under. Its own name: its aria-label, the label made for it (not the label of one choice of a group, a radio
    // button), else the nearest caption around it (a cell's label, a column's heading, the label Joomla hides from
    // view in a table row, a group's legend). A field in a row of a block of the form (the price rows, a subform's
    // rows, a table's rows, the pictures) is said with the block's own label and the row's number, a translation
    // with its language, a row added as new, a row gone as removed. A field of the variants grid is said by the
    // grid's tab. For example "Prices, row 1: Price", "Description (English)", "Page sections, row 2: new".
    const ROW = '.price-row, .subform-repeatable-group, tbody > tr, [data-media-id]';

    const say = (key, ...values) => values.reduce(
        (text, value, index) => text.split('%' + (index + 1) + '$s').join(String(value)),
        Joomla.Text._(key),
    );

    // What the screen shows of a caption: innerText leaves out what CSS hides (the words of the price row's other
    // mode) and is the plain text of a block not drawn (another tab). The star of a required field is left out.
    const textOf = (node) => node ? String(node.innerText || node.textContent || '').replace(/\s+/g, ' ').replace(/\s*\*$/, '').trim() : '';

    // A choice of a group (a radio button, one box of several) is labelled by its choice: the group's caption names it.
    const isChoice = (element) => element.type === 'radio' || (element.type === 'checkbox' && /\[\]$/.test(element.name));

    // The caption a block shows for what it holds: a Joomla field's label (shown, or hidden from view), a group's
    // legend, a cell's own label (one that wraps no field and names no choice), a column's heading.
    const captionIn = (node) => {
        if (node.tagName === 'TD' || node.tagName === 'TH') {
            const table = node.closest('table');
            const heads = table && table.tHead && table.tHead.rows.length ? table.tHead.rows[0].cells : null;

            return heads && heads[node.cellIndex] ? textOf(heads[node.cellIndex]) : '';
        }

        if (node.classList.contains('control-group')) {
            return textOf(node.querySelector(':scope > .control-label, :scope > .visually-hidden'));
        }

        if (node.tagName === 'FIELDSET') {
            return textOf(node.querySelector(':scope > legend'));
        }

        const caption = [...node.children].find((child) => child.classList.contains('price-cell-caption')
            || (child.tagName === 'LABEL' && !child.querySelector('input, select, textarea') && !(child.control && isChoice(child.control))));

        return textOf(caption);
    };

    // The nearest caption from a node up to (not including) stop.
    const captionFrom = (node, stop) => {
        for (let current = node; current && current !== stop; current = current.parentElement) {
            const caption = captionIn(current);

            if (caption !== '') {
                return caption;
            }
        }

        return '';
    };

    const ownName = (element, stop) => {
        if (!isChoice(element)) {
            for (const label of element.labels || []) {
                if (textOf(label) !== '') {
                    return textOf(label);
                }
            }
        }

        return captionFrom(element.parentElement, stop);
    };

    // The language of a translation: the flag beside its box, or the tab of its language in a translated editor.
    const languageOf = (element) => {
        const item = element.closest('.ml-field-item');

        if (item) {
            const flag = item.querySelector('.ml-field-flag');

            return flag ? (flag.getAttribute('title') || textOf(flag)) : '';
        }

        const panel = element.closest('joomla-tab-element');
        const tabs = panel ? panel.closest('joomla-tab') : null;

        if (tabs && tabs.id.indexOf('mlEditor_') === 0) {
            return textOf(tabs.querySelector('[aria-controls="' + CSS.escape(panel.id) + '"]'));
        }

        return '';
    };

    // The field posted under a name: the one shown when a hidden twin shares it (a box's unchecked value).
    const fieldNamed = (name) => {
        const form = itemForm();
        const fields = form ? [...form.querySelectorAll('[name="' + CSS.escape(name) + '"]')] : [];

        return fields.find((field) => field.type !== 'hidden') || fields[0] || null;
    };

    const rowNumber = (row) => [...row.parentElement.children].filter((sibling) => sibling.matches(ROW)).indexOf(row) + 1;

    // A row none of whose fields the form held when the page was drawn.
    const isNewRow = (row) => ![...row.querySelectorAll('[name]')].some((field) => formBaseline && formBaseline.has(field.name));

    // The block that held a field gone from the screen: the element its rows are posted under (data-control of the
    // price rows, name of a Joomla subform), else another row still posted under the same name.
    const blockHolding = (name) => {
        const form = itemForm();

        for (let prefix = name.replace(/\[[^[\]]*\]$/, ''); prefix.indexOf('[') !== -1; prefix = prefix.replace(/\[[^[\]]*\]$/, '')) {
            const holder = form.querySelector('[data-control="' + CSS.escape(prefix) + '"], joomla-field-subform[name="' + CSS.escape(prefix) + '"]');

            if (holder) {
                return captionFrom(holder, form);
            }

            const sibling = [...form.querySelectorAll('[name^="' + CSS.escape(prefix + '[') + '"]')].find((field) => field.closest(ROW));

            if (sibling) {
                return captionFrom(sibling.closest(ROW).parentElement, form);
            }
        }

        return '';
    };

    const labelFor = (name) => {
        if (GRID_NAME.test(name)) {
            return Joomla.Text._('COM_ALFA_TAB_ITEM_COMBINATIONS');
        }

        const form = itemForm();
        const element = fieldNamed(name);

        if (!element) {
            const block = blockHolding(name);

            return block !== '' ? say('COM_ALFA_COMBINATION_DIRTY_ROW_REMOVED', block) : Joomla.Text._('COM_ALFA_COMBINATION_DIRTY_OTHER');
        }

        const language = languageOf(element);
        const inLanguage = (text) => (language !== '' && text !== '' ? say('COM_ALFA_COMBINATION_DIRTY_LANGUAGE', text, language) : text);
        const row = element.closest(ROW);

        // An aria-label is the field's whole name, its row's included (the labels table: "Shown: Sale").
        if (element.getAttribute('aria-label')) {
            return inLanguage(element.getAttribute('aria-label').trim());
        }

        if (!row) {
            return inLanguage(ownName(element, form)) || Joomla.Text._('COM_ALFA_COMBINATION_DIRTY_OTHER');
        }

        const block = captionFrom(row.parentElement, form);
        const number = rowNumber(row);

        if (isNewRow(row)) {
            return say('COM_ALFA_COMBINATION_DIRTY_ROW_ADDED', block, number);
        }

        const field = inLanguage(ownName(element, row));

        return field !== '' ? say('COM_ALFA_COMBINATION_DIRTY_ROW_FIELD', block, number, field) : say('COM_ALFA_COMBINATION_DIRTY_ROW', block, number);
    };

    const changedFieldLabels = () => {
        const now = formState();
        const before = formBaseline || new Map();
        const labels = [];
        const add = (label) => {
            if (label !== '' && !labels.includes(label)) {
                labels.push(label);
            }
        };

        for (const name of new Set([...before.keys(), ...now.keys()])) {
            if ((before.get(name) || []).join('\u0001') !== (now.get(name) || []).join('\u0001')) {
                add(labelFor(name));
            }
        }

        // Rows moved and nothing else: the same values in another order (a subform's rows, the pictures), said by the
        // block whose first field out of place sits in.
        const kept = (state) => [...state.keys()].filter((name) => before.has(name) && now.has(name));
        const was = kept(before);
        const moved = kept(now).find((name, index) => name !== was[index]);

        if (moved !== undefined) {
            const element = fieldNamed(moved);
            const row = element ? element.closest(ROW) : null;
            const block = row ? captionFrom(row.parentElement, itemForm()) : (element ? ownName(element, itemForm()) : '');

            add(block !== '' ? say('COM_ALFA_COMBINATION_DIRTY_ORDER', block) : Joomla.Text._('COM_ALFA_COMBINATION_DIRTY_OTHER'));
        }

        return labels;
    };

    // The guard of the editors that save directly: while the product has unsaved changes they cannot open, since
    // the page is drawn again after their save. The administrator's own popup names what changed and offers to save
    // the product now; the editor asked for opens again once the page is back (reopenKey carries which one).
    const reopenKey = () => 'alfaStudioReopen:' + itemId();

    const guard = (reopen) => {
        Alfa.confirm([Joomla.Text._('COM_ALFA_COMBINATION_DIRTY_GUARD'), Joomla.Text._('COM_ALFA_COMBINATION_DIRTY_CHANGED')], {
            title: Joomla.Text._('COM_ALFA_COMBINATION_DIRTY_TITLE'),
            confirm: Joomla.Text._('COM_ALFA_COMBINATION_DIRTY_SAVE_NOW'),
            icon: 'icon-save',
            list: changedFieldLabels(),
        }).then((yes) => {
            if (yes) {
                sessionStorage.setItem(reopenKey(), JSON.stringify(reopen));
                Joomla.submitbutton('item.apply');
            }
        });
    };

    // A refusal from one of this screen's endpoints, in its own words, in the administrator's own popup: shown as
    // markup when the answer says so (data.markup: the names escaped, the order lines linked), as text otherwise. The
    // second script of this file reaches it as Alfa.refused.
    const refusedDialog = (message, markup) => {
        Alfa.alert(message, { title: Joomla.Text._('COM_ALFA_COMBI_REFUSED_TITLE'), html: !!markup });
    };

    window.Alfa = window.Alfa || {};
    Alfa.refused = refusedDialog;

    document.addEventListener('DOMContentLoaded', () => {
        const wanted = sessionStorage.getItem(reopenKey());

        if (wanted === null) {
            return;
        }

        sessionStorage.removeItem(reopenKey());

        const reopen = JSON.parse(wanted);

        if (reopen.studio !== undefined) {
            openStudio(triggers()[reopen.studio], reopen.tab || '', reopen.location || '');
        } else if (reopen.popup) {
            document.querySelector('[data-bs-toggle="modal"][data-bs-target="' + reopen.popup + '"]')?.click();
        }
    });

    // < 2/6 > navigation injected into the NATIVE modal-header, beside the title.
    const ensureHeaderNav = () => {
        const header = modal()?.querySelector('.modal-header');

        if (!header || header.querySelector('.studio-nav')) {
            return;
        }

        const nav = document.createElement('div');
        nav.className = 'studio-nav';
        nav.innerHTML = '<button type="button" class="studio-prev" aria-label="prev">&lsaquo;</button>'
            + '<span class="studio-counter"></span>'
            + '<button type="button" class="studio-next" aria-label="next">&rsaquo;</button>';
        header.insertBefore(nav, header.querySelector('.btn-close'));

        nav.querySelector('.studio-prev').addEventListener('click', () => navigate(-1));
        nav.querySelector('.studio-next').addEventListener('click', () => navigate(1));
    };

    // Once the Studio dialog is on screen: a box focused before it would lose its focus to the dialog as it opens.
    const whenShown = (then) => {
        const shell = modal();

        if (shell && shell.classList.contains('show')) {
            then();
        } else if (shell) {
            shell.addEventListener('shown.bs.modal', then, { once: true });
        }
    };

    // The variant's stock box at a location (data-stock-location, layout combinations.locationstock), in view and
    // focused, so the figure asked for is the one being typed.
    const focusLocation = (view, locationId) => {
        const box = view.contentDocument?.querySelector('[data-stock-location="' + CSS.escape(String(locationId)) + '"]');

        if (!box) {
            return;
        }

        box.scrollIntoView({ block: 'center', behavior: 'instant' });
        box.focus();
        box.select();
    };

    const showVariant = (index, tabId, locationId) => {
        const list = triggers();
        const trigger = list[index];
        const view = frame();
        const shell = modal();

        if (!trigger || !view || !shell) {
            return;
        }

        currentIndex = index;
        studioDirty = false;

        const loaded = view.dataset.current === trigger.dataset.src;

        if (loaded && tabId) {
            // The same variant is already loaded: its window switches to the asked tab itself.
            view.contentDocument?.querySelector('#combinationStudioTabs [aria-controls="' + tabId + '"]')?.click();
        }

        if (locationId) {
            if (loaded) {
                whenShown(() => focusLocation(view, locationId));
            } else {
                view.addEventListener('load', () => whenShown(() => focusLocation(view, locationId)), { once: true });
            }
        }

        if (!loaded) {
            // The next variant opens on the tab the current one shows, at the same point of the page. The
            // tab is read from the studio's own tabset, its direct children only: a tab nested in one of
            // them (a per-language editor has its own tabs) is active too and would be taken for it. The
            // tab's id travels in the address's fragment, which Joomla's tab element reads as its page
            // loads; the scroll position is put back once the new document has loaded.
            const doc = view.contentDocument;
            const tabset = doc ? doc.getElementById('combinationStudioTabs') : null;
            const tab = tabset ? tabset.querySelector(':scope > joomla-tab-element[active]') : null;
            // A tab asked for (the grid's image opens the Images tab) wins over the one the current variant shows.
            const wanted = tabId || (tab ? tab.id : '');
            const scrollTop = doc && doc.scrollingElement ? doc.scrollingElement.scrollTop : 0;

            if (scrollTop > 0) {
                view.addEventListener('load', () => {
                    const loaded = view.contentDocument;

                    if (loaded && loaded.scrollingElement) {
                        loaded.scrollingElement.scrollTop = scrollTop;
                    }
                }, { once: true });
            }

            view.src = trigger.dataset.src + (wanted ? '#' + wanted : '');
            view.dataset.current = trigger.dataset.src;
        }

        view.title = trigger.dataset.label || '';

        const title = shell.querySelector('.modal-title');

        if (title) {
            title.textContent = trigger.dataset.label || '';
        }

        const counter = shell.querySelector('.studio-counter');

        if (counter) {
            counter.textContent = (index + 1) + ' / ' + list.length;
            shell.querySelector('.studio-prev').disabled = index === 0;
            shell.querySelector('.studio-next').disabled = index === list.length - 1;
        }
    };

    const navigate = (delta) => {
        const next = currentIndex + delta;

        if (next < 0 || next >= triggers().length) {
            return;
        }

        // Unsaved Studio edits: asked first in the administrator's own popup.
        if (studioDirty) {
            Alfa.confirm(Joomla.Text._('COM_ALFA_COMBINATION_NAV_DIRTY'), {
                title: Joomla.Text._('COM_ALFA_COMBINATION_NAV_DIRTY_TITLE'),
                confirm: Joomla.Text._('COM_ALFA_COMBINATION_NAV_DIRTY_GO'),
            }).then((yes) => {
                if (yes) {
                    showVariant(next);
                }
            });

            return;
        }

        showVariant(next);
    };

    // Scroll restoration after a deferred reload (key carries the item id so
    // different items never inherit each other's position).
    const scrollKey = () => 'alfaScroll:' + (new URLSearchParams(window.location.search).get('id') || '0');

    document.addEventListener('DOMContentLoaded', () => {
        const saved = sessionStorage.getItem(scrollKey());

        if (saved !== null) {
            sessionStorage.removeItem(scrollKey());
            window.scrollTo({ top: parseInt(saved, 10), behavior: 'instant' });
        }
    });

    // Name column: typing into a secondary-language box pins that cell open, so
    // blurring never hides a name just entered. The collapsed state is otherwise
    // pure CSS (:focus-within); this only sets the attribute the stylesheet reads.
    document.addEventListener('input', (event) => {
        const secondary = event.target.closest('.variant-name .ml-field-item.is-secondary');

        if (secondary && event.target.value.trim() !== '') {
            secondary.closest('[data-variant-name]').setAttribute('data-expanded', '');
        }
    });

    // Drag-to-reorder: option lists (per field) + the variations grid. The DOM
    // order IS the saved order: the item form posts rows in document order and
    // the item save numbers them by position, so a drag changes what the form
    // would post and nothing else (no extra request). Re-inits cleanly after a reload.
    const initSortables = () => {
        if (!window.Sortable) {
            return;
        }

        // Value order: drag the rows inside one group (the row handle).
        document.querySelectorAll('[data-sortable-options], [data-sortable-info]').forEach((list) => {
            if (list.dataset.sortableBound) {
                return;
            }

            list.dataset.sortableBound = '1';
            window.Sortable.create(list, {
                handle: '.sortable-handler',
                draggable: '.settings-row',
                animation: 150,
            });
        });

        // Group order: drag a whole option/info FIELD group by its header handle. Each
        // group posts its field id (jform[field_order][]) in document order, so the
        // item save numbers them (saveItemFieldOrder). The group handle is .group-drag,
        // distinct from the row handle, so the two levels never clash.
        document.querySelectorAll('[data-options-list], [data-info-list]').forEach((list) => {
            if (list.dataset.groupSortableBound) {
                return;
            }

            list.dataset.groupSortableBound = '1';
            window.Sortable.create(list, {
                handle: '.group-drag',
                draggable: '.settings-group',
                animation: 150,
            });
        });

        // Variations: ONE order per dimension (Size, Color, ...), driven by dragging a
        // row. A drop changes EXACTLY the dimension you crossed (the first dimension
        // where the dragged row differs from the neighbour it landed against):
        //   - cross a Size  -> the Size order changes -> the WHOLE group moves;
        //   - reorder within a Size -> the Color order changes -> it applies to EVERY
        //     Size (consistent, at any depth).
        // Then we re-sort all rows by the value tuple, so groups never split and no
        // other dimension is touched (no side effects).
        const gridTuple = (row) => (row.dataset.tuple || '').split('-');

        const gridRows = (container) => Array.prototype.slice.call(container.querySelectorAll(':scope > tr'));

        // Per-dimension value order from the CURRENT (grouped) rows: first appearance.
        const dimensionOrders = (rows) => {
            const depth = rows.length ? gridTuple(rows[0]).length : 0;
            const orders = [];

            for (let d = 0; d < depth; d += 1) {
                const seen = Object.create(null);
                const list = [];

                rows.forEach((row) => {
                    const value = gridTuple(row)[d];

                    if (!seen[value]) {
                        seen[value] = true;
                        list.push(value);
                    }
                });

                orders.push(list);
            }

            return orders;
        };

        // Captured at drag start (rows still grouped), so we update only what moved.
        let comboPreOrder = null;

        const applyVariantOrder = (container, dragged, movedDown) => {
            const rows = gridRows(container);

            if (rows.length < 2 || !comboPreOrder) {
                return;
            }

            const orders = comboPreOrder.map((list) => list.slice());
            const ref = movedDown ? dragged.previousElementSibling : dragged.nextElementSibling;

            if (ref && ref.dataset.tuple) {
                const dt = gridTuple(dragged);
                const rt = gridTuple(ref);
                let changed = -1;

                for (let d = 0; d < dt.length; d += 1) {
                    if (dt[d] !== rt[d]) {
                        changed = d;
                        break;
                    }
                }

                if (changed !== -1) {
                    // Move the dragged value next to the neighbour's value in THAT dimension.
                    const order = orders[changed].filter((value) => value !== dt[changed]);
                    const at = order.indexOf(rt[changed]);

                    order.splice(movedDown ? at + 1 : at, 0, dt[changed]);
                    orders[changed] = order;
                }
            }

            const rank = orders.map((list) => {
                const map = Object.create(null);
                list.forEach((value, index) => { map[value] = index; });
                return map;
            });

            rows.sort((a, b) => {
                const ta = gridTuple(a);
                const tb = gridTuple(b);

                for (let d = 0; d < ta.length; d += 1) {
                    if (rank[d][ta[d]] !== rank[d][tb[d]]) {
                        return rank[d][ta[d]] - rank[d][tb[d]];
                    }
                }

                return 0;
            });

            // Minimal DOM reconcile: only the rows that are out of place move (the row
            // you dragged is already where you dropped it, so it stays put; no stick),
            // the matching rows in the other groups slide into the same order.
            let anchor = container.firstElementChild;

            rows.forEach((row) => {
                if (row === anchor) {
                    anchor = anchor.nextElementSibling;
                } else {
                    container.insertBefore(row, anchor);
                }
            });
        };

        const grid = document.querySelector('[data-sortable-combinations]');

        if (grid && !grid.dataset.sortableBound) {
            grid.dataset.sortableBound = '1';
            window.Sortable.create(grid, {
                // No settle animation: the order is re-computed on drop, so SortableJS
                // would animate the row to where you LET GO and then it would jump to the
                // final sorted spot ("animate then jump" = the intermittent lag). Instant
                // placement is consistent and snappier on these heavy rows.
                handle: '.sortable-handler',
                draggable: 'tr',
                animation: 0,
                onStart: () => { comboPreOrder = dimensionOrders(gridRows(grid)); },
                onEnd: (event) => {
                    applyVariantOrder(grid, event.item, event.newIndex > event.oldIndex);
                },
            });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSortables);
    } else {
        initSortables();
    }

    const close = () => {
        modalApi()?.hide();
    };

    // DEFERRED reload on EVERY close path (Save, Close button, Esc, backdrop):
    // bootstrap fires hidden.bs.modal for all of them.
    document.addEventListener('hidden.bs.modal', (event) => {
        if (event.target !== modal()) {
            return;
        }

        modalOpen = false;

        if (pendingReload) {
            pendingReload = false;
            reloadItemPage();
        }
    });

    const reloadItemPage = () => {
        const form = itemForm();

        if (!form) {
            window.location.reload();

            return;
        }

        sessionStorage.setItem(scrollKey(), String(window.scrollY));

        // Core FormController::reload(): token-checked, stashes the posted form
        // data in user state (unsaved field values survive the round-trip) and
        // redirects back to the edit view; the grid re-reads the fresh DB state.
        form.querySelector('input[name="task"]').value = 'item.reload';

        // Painted first, then submitted; see Alfa.loader.showThen().
        Alfa.loader.showThen(function () { form.submit(); });
    };

    // A variant's Edit window (the Studio), from its row's Edit trigger: on the tab asked for (the Images tab for the
    // grid's image, the Stock or Prices tab for a locked cell, data-open-tab) and, for a location's figure, at that
    // location's box (data-open-location). Without a tab the next variant opens on the tab the current one shows.
    // While the product has unsaved changes the guard asks to save it first: the Studio saves directly, and the page
    // is drawn again after its save.
    function openStudio(trigger, tabId, locationId) {
        if (!trigger) {
            return;
        }

        const index = triggers().indexOf(trigger);

        if (isItemFormDirty()) {
            guard({ studio: index, tab: tabId || '', location: locationId || '' });

            return;
        }

        ensureHeaderNav();
        showVariant(index, tabId || '', locationId || '');
        modalOpen = true;
        modalApi()?.show();
    }

    // A locked cell (stock kept at several locations, several price rows, stock not tracked) opens its row's Edit
    // window where its figures are changed.
    const openRowEdit = (cell) => openStudio(
        cell.closest('tr')?.querySelector('[data-studio-open]'),
        cell.dataset.openTab || '',
        cell.dataset.openLocation || '',
    );

    // A locked cell is a span with the role of a button: Enter and Space open it as a click does. A real button
    // (a location's figure) is opened by its own click.
    document.addEventListener('keydown', (event) => {
        const cell = event.target.closest('[data-open-edit]');

        if ((event.key === 'Enter' || event.key === ' ') && cell && cell.tagName !== 'BUTTON') {
            event.preventDefault();
            openRowEdit(cell);
        }
    });

    // THE DELETE OF VARIANTS, asked the moment it is pressed: the server judges it by the item save's own rule
    // (item.combinationDeleteCheck). The variants nothing holds back leave the grid and are deleted when the product is
    // saved, which judges them again before it deletes anything; for the others the administrator's own popup says
    // why and what to do, with a button that opens each one's stock (the markup the server drew for it, layout
    // combinations.deleterefused). When the check cannot be asked (the network), the delete is left to the save's own
    // check.
    const markRemoved = (row) => {
        const id = parseInt(row.dataset.combinationId || '0', 10);
        const deleted = document.getElementById('deleted-combination-ids');

        if (id > 0 && deleted) {
            deleted.value = deleted.value ? deleted.value + ',' + id : String(id);
        }

        row.remove();
    };

    const deleteRows = async (rows, button) => {
        const ids = rows.map((row) => String(row.dataset.combinationId || '')).filter((id) => id !== '' && id !== '0');
        const params = new URLSearchParams();
        let json = null;

        params.set(Joomla.getOptions('csrf.token', ''), '1');
        params.set('id', document.querySelector('[data-field-settings]')?.dataset.itemId || '0');
        ids.forEach((id) => params.append('ids[]', id));

        if (button) {
            button.disabled = true;
        }

        try {
            const response = await fetch('index.php?option=com_alfa&task=item.combinationDeleteCheck&format=json', {
                method: 'POST',
                body: params,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });

            json = await response.json();
        } catch (error) {
            json = null;
        }

        if (button) {
            button.disabled = false;
        }

        if (refused(json)) {
            if (json.message) {
                refusedDialog(json.message, false);
            }

            return;
        }

        const allowed = json && json.data && Array.isArray(json.data.allowed) ? json.data.allowed.map(String) : ids;

        rows.filter((row) => allowed.includes(String(row.dataset.combinationId))).forEach(markRemoved);
        updateBulkBar();

        if (json && json.data && json.data.refused) {
            Alfa.alert(String(json.data.html || ''), { title: Joomla.Text._('COM_ALFA_COMBI_DELETE_REFUSED_TITLE'), html: true });
        }
    };

    document.addEventListener('click', (event) => {
        const lockedOpen = event.target.closest('[data-open-edit]');

        if (lockedOpen) {
            openRowEdit(lockedOpen);

            return;
        }

        // The grid's image: the variant's window on its Images tab.
        const images = event.target.closest('[data-studio-images]');

        if (images) {
            openStudio(images.closest('tr')?.querySelector('[data-studio-open]'), 'combo-media', '');

            return;
        }

        const trigger = event.target.closest('[data-studio-open]');

        if (trigger) {
            openStudio(trigger, '', '');

            return;
        }

        // A refused delete's dialog: the variant's window on its Stock tab, where its stock is brought to zero.
        const openStock = event.target.closest('[data-delete-open-stock]');

        if (openStock) {
            const row = document.querySelector('tr[data-combination-id="' + CSS.escape(openStock.dataset.deleteOpenStock) + '"]');

            openStock.closest('joomla-dialog')?.close();
            openStudio(row?.querySelector('[data-studio-open]'), 'combo-logistics', '');

            return;
        }

        const remove = event.target.closest('[data-combination-remove]');

        if (remove) {
            const row = remove.closest('[data-combination-id]');

            if (row) {
                deleteRows([row], remove);
            }
        }
    });

    // THE IMAGE COLUMN'S DROP ZONE. A variant without an image takes a dropped or chosen file into the cell's own file
    // input, which the product form posts with its Save: the image is stored then, with the product, as the variant's
    // image, and a form closed without saving sends nothing. The cell's layout holds the preview, the note that says
    // when it is stored and the button that takes the file back out; this only fills and shows them. A file is checked
    // first as the Images tab checks one (the shop's image types, the upload limit), so the form never keeps
    // one its Save could not take.
    const imageCellOf = (node) => node.closest('[data-variant-image]');
    const previewUrls = new WeakMap();

    const megabytes = (bytes) => (bytes / 1048576).toFixed(1) + ' MB';

    const takesImage = (file) => {
        const mimes = Joomla.getOptions('com_alfa.mimes', []);
        const types = Array.isArray(mimes) ? mimes : Object.values(mimes || {});
        const most = Number(Joomla.getOptions('com_alfa.maxUploadSize', 0)) || 0;
        let refusal = '';

        if (!String(file.type).startsWith('image/') || (types.length > 0 && !types.includes(file.type))) {
            refusal = Joomla.Text._('COM_ALFA_MEDIA_MIME_NOT_SUPPORTED').replace('%s', file.type || file.name);
        } else if (most > 0 && file.size > most) {
            refusal = Joomla.Text._('COM_ALFA_MEDIA_FILE_TOO_LARGE')
                .replace('%s', file.name).replace('%s', megabytes(file.size)).replace('%s', megabytes(most));
        }

        if (refusal !== '' && Joomla.renderMessages) {
            Joomla.renderMessages({ error: [refusal] });
        }

        return refusal === '';
    };

    // The cell as its input holds it now: the chosen file's preview with its note and its button, or the empty zone.
    const showChosen = (cell) => {
        const input = cell.querySelector('[data-variant-image-file]');
        const preview = cell.querySelector('[data-variant-image-preview]');
        const file = input && input.files && input.files.length ? input.files[0] : null;
        const before = previewUrls.get(cell);

        if (before) {
            URL.revokeObjectURL(before);
            previewUrls.delete(cell);
        }

        if (preview && file) {
            const url = URL.createObjectURL(file);

            previewUrls.set(cell, url);
            preview.src = url;
        } else if (preview) {
            preview.removeAttribute('src');
        }

        cell.toggleAttribute('data-chosen', !!file);
        cell.querySelectorAll('[data-variant-image-picked]').forEach((part) => {
            part.hidden = !file;
        });
        cell.querySelectorAll('[data-variant-image-empty]').forEach((part) => {
            part.hidden = !!file;
        });
    };

    document.addEventListener('change', (event) => {
        const input = event.target.closest('[data-variant-image-file]');
        const cell = input ? imageCellOf(input) : null;

        if (!cell) {
            return;
        }

        if (input.files && input.files.length && !takesImage(input.files[0])) {
            input.value = '';
        }

        showChosen(cell);
    });

    document.addEventListener('click', (event) => {
        const clear = event.target.closest('[data-variant-image-clear]');
        const input = clear ? imageCellOf(clear)?.querySelector('[data-variant-image-file]') : null;

        if (!input) {
            return;
        }

        input.value = '';
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    ['dragenter', 'dragover'].forEach((type) => document.addEventListener(type, (event) => {
        const zone = event.target.closest('[data-variant-image-drop]');

        if (!zone) {
            return;
        }

        event.preventDefault();
        zone.toggleAttribute('data-over', true);
    }));

    document.addEventListener('dragleave', (event) => {
        const zone = event.target.closest('[data-variant-image-drop]');

        if (zone && !zone.contains(event.relatedTarget)) {
            zone.toggleAttribute('data-over', false);
        }
    });

    // A dropped file goes into the cell's input, as a chosen one does, and is checked and shown by its change.
    document.addEventListener('drop', (event) => {
        const zone = event.target.closest('[data-variant-image-drop]');

        if (!zone) {
            return;
        }

        event.preventDefault();
        zone.toggleAttribute('data-over', false);

        const file = event.dataTransfer && event.dataTransfer.files.length ? event.dataTransfer.files[0] : null;
        const input = imageCellOf(zone)?.querySelector('[data-variant-image-file]');

        if (!file || !input) {
            return;
        }

        const kept = new DataTransfer();

        kept.items.add(file);
        input.files = kept.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });

    // Generator / filter / bulk tools
    const tools = () => document.querySelector('.combi-tools');
    const gridRows = () => [...document.querySelectorAll('.combinations tbody tr')];

    // The generator lives in its own modal; the Generate button sits in the
    // modal FOOTER, outside [data-generator]; resolve both document-wide.
    const generator = () => document.querySelector('[data-generator]');
    const generateButton = () => document.querySelector('[data-generate]');

    // Free choice: ANY subset of fields (>=1 value somewhere). Locked (existing
    // combinations): EVERY field of the locked dimension set needs >=1 value:
    // the depth lock keeps all combinations on the same set.
    const updateGenerateState = () => {
        const shell = generator();
        const button = generateButton();

        if (!shell || !button) {
            return;
        }

        const fields = [...shell.querySelectorAll('[data-generator-field]:not([data-locked-out])')];
        const ready = shell.dataset.locked === '1'
            ? fields.every((field) => field.querySelector('input:checked'))
            : fields.some((field) => field.querySelector('input:checked'));
        button.disabled = !ready;
    };

    const generate = async () => {
        const shell = generator();
        const button = generateButton();
        const params = new URLSearchParams();
        params.set(Joomla.getOptions('csrf.token', ''), '1');
        params.set('id', shell.dataset.itemId);

        for (const field of shell.querySelectorAll('[data-generator-field]:not([data-locked-out])')) {
            for (const value of field.querySelectorAll('input:checked')) {
                params.append('values[' + field.dataset.generatorField + '][]', value.value);
            }
        }

        button.disabled = true;

        try {
            const response = await fetch('index.php?option=com_alfa&task=item.generateCombinations&format=json', {
                method: 'POST',
                body: params,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            // An answer that cannot be read (a server error's page) is a refusal with its own sentence.
            const json = await Alfa.refusal.read(response);

            if (refused(json)) {
                // The server refused: verbatim to the admin, never the "all exist" notice.
                if (json.message) {
                    refusedDialog(json.message, !!json.data && json.data.markup === true);
                }
            } else if (json?.data?.created > 0 || json?.data?.reordered) {
                // Fresh rows created, or the dimension order changed: re-render through
                // item.reload (unsaved item form state survives, scroll is restored).
                reloadItemPage();

                return;
            } else {
                refusedDialog(Joomla.Text._('COM_ALFA_COMBI_GENERATE_NONE'), false);
            }
        } catch (error) {
            // No answer at all (the network): said over the popup, which stays as it is.
            refusedDialog(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), false);
        }

        button.disabled = false;
        updateGenerateState();
    };

    // Operation cycler: ONE button in front of the amount; click cycles the
    // operation. Shared by the grid quick-adjust, the options rows and the
    // Studio price editor (this asset loads on both pages).
    const OPERATIONS = ['+', '-', '%', '-%'];
    const OPERATION_LABELS = { '+': '+', '-': '\u2212', '%': '+%', '-%': '\u2212%' };

    document.addEventListener('click', (event) => {
        const cycle = event.target.closest('[data-op-cycle]');

        if (!cycle) {
            return;
        }

        const hidden = cycle.closest('.op-cycle').querySelector('input[type="hidden"]');
        const next = OPERATIONS[(OPERATIONS.indexOf(hidden.value) + 1) % OPERATIONS.length];
        hidden.value = next;
        cycle.textContent = OPERATION_LABELS[next];
        cycle.title = OPERATION_LABELS[next];

        // The grid quick-adjust mirrors a live final price; the operation is part
        // of that sum, so cycling it must refresh the preview too.
        const quick = cycle.closest('.quick-adjust');

        if (quick) {
            recomputeQuickFinal(quick);
        }

        // In the Studio popup the op lives inside a price-row; nudge prices.js to
        // re-derive that row's final via its amount input.
        const priceRow = cycle.closest('.price-row');

        if (priceRow) {
            priceRow.querySelector('[data-price-value]')?.dispatchEvent(new Event('input', { bubbles: true }));
        }
    });

    // Generic value cycler: a prefix button that walks a fixed value list, same
    // chrome as the op-cycle. Used for the quick mode (price/adjust) and the
    // adjust target (net/gross). The values + labels travel on the wrapper.
    document.addEventListener('click', (event) => {
        const wrap = event.target.closest('[data-cycle]');

        if (!wrap || !event.target.closest('button')) {
            return;
        }

        const values = (wrap.dataset.cycleValues || '').split(',').filter(Boolean);

        if (!values.length) {
            return;
        }

        const labels = JSON.parse(wrap.dataset.cycleLabels || '{}');
        const hidden = wrap.querySelector('input[type="hidden"]');
        const next = values[(values.indexOf(hidden.value) + 1) % values.length];
        const button = wrap.querySelector('button');

        hidden.value = next;
        button.textContent = labels[next] || next;
        button.title = labels[next] || next;

        // The quick mode cycler also shows/hides the adjust-only controls.
        if (wrap.hasAttribute('data-quick-mode')) {
            const quick = wrap.closest('.quick-adjust');

            if (quick) {
                quick.querySelectorAll('.adjust-only').forEach((el) => {
                    el.hidden = next === 'price';
                });
                quick.dataset.quickMode = next;
            }
        }

        const cycled = wrap.closest('.quick-adjust');

        if (cycled) {
            recomputeQuickFinal(cycled);
        }
    });

    // Quick edit final price (TWO-WAY): final = a*net + b for a set price, or the
    // item base +/- adjust for an adjust. The item's any-context coefficient set,
    // plus one for each discount rules switch the variants hold (sets: apply,
    // excluded), derived client-side (no per-row server cost). Typing the net
    // value computes the final; typing the final back-computes the net value /
    // adjust amount (which is what gets posted).
    const QUICK_COEF = Joomla.getOptions('com_alfa.combinations.priceCoef', { a: 1, b: 0, taxFactor: 1, decimals: 2, baseNet: 0, baseSale: false, discounts: [] });
    const TAX = QUICK_COEF.taxFactor || 1;

    // The after-discounts figure as the shop writes the product currency's amounts (AlfapricesField::figureFormat()),
    // the same as a price row's: "11,16" where the currency writes a comma, "1.234,50" with a dot between thousands.
    const quickFigure = (amount) => {
        const fixed = Math.abs(amount).toFixed(QUICK_COEF.decimals);
        const [whole, part] = fixed.split('.');
        const tsep = QUICK_COEF.thousandSeparator ?? '';
        const grouped = tsep === '' ? whole : whole.replace(/\B(?=(\d{3})+(?!\d))/g, tsep);

        return (amount < 0 && Number(fixed) !== 0 ? '-' : '') + grouped + (part === undefined ? '' : (QUICK_COEF.decimalSeparator ?? '.') + part);
    };

    const applyOp = (base, op, amount) => {
        switch (op) {
            case '-': return base - amount;
            case '%': return base * (1 + amount / 100);
            case '-%': return base * (1 - amount / 100);
            default: return base + amount;
        }
    };

    const inverseOp = (base, op, result) => {
        switch (op) {
            case '-': return base - result;
            case '%': return base ? (result / base - 1) * 100 : 0;
            case '-%': return base ? (1 - result / base) * 100 : 0;
            default: return result - base;
        }
    };

    const quickContext = (quick) => ({
        mode: quick.querySelector('[data-quick-mode] input[type="hidden"]')?.value || 'adjust',
        op: quick.querySelector('.op-cycle:not([data-cycle]) input[type="hidden"]')?.value || '+',
        target: quick.querySelector('[data-cycle]:not([data-quick-mode]) input[type="hidden"]')?.value || 'final',
    });

    // The variant's NET price from whatever sits in the value input: a set price
    // is the net itself; an adjust applies the op on the item base net (start) or
    // on the pre-tax-grossed base then divides back (final/gross target), never
    // below zero, as the engine floors it (the save refuses such a change).
    const variantNetFrom = (value, mode, op, target) => {
        if (mode === 'price') {
            return value;
        }

        return Math.max(0, target === 'start'
            ? applyOp(QUICK_COEF.baseNet, op, value)
            : applyOp(QUICK_COEF.baseNet * TAX, op, value) / TAX);
    };

    // The coefficient set of the discount rules a row's variant takes: its own switch's set (apply, excluded), else
    // the product's.
    const coefOf = (quick) => QUICK_COEF.sets?.[quick.dataset.quickRules] ?? QUICK_COEF;

    // The engine's result for the row ("after discounts"): the row's own sale in
    // price mode, or the item's sale base in adjust mode, takes no regular
    // discount; otherwise final = a*net + b, and never below zero: a fixed amount
    // is capped at what the line holds, so a unit below it is charged nothing.
    const afterDiscounts = (quick, variantNet, mode) => {
        const saleType = quick.dataset.quickSaleType || '';

        if (mode === 'price' && saleType !== '') {
            // The engine floors a sale at zero.
            const sale = Math.max(0, parseFloat(quick.dataset.quickSaleValue));

            return saleType === 'final' ? sale : sale * TAX;
        }

        if (mode === 'adjust' && QUICK_COEF.baseSale) {
            return variantNet * TAX;
        }

        const coef = coefOf(quick);

        return Math.max(0, coef.a * variantNet + coef.b);
    };

    // Read-only "after discounts" figure. The element only exists when a
    // discount runs, so a missing node is a no-op.
    const writeQuickAfter = (quick, variantNet, mode) => {
        const after = quick.querySelector('[data-quick-after]');

        if (!after) {
            return;
        }

        const value = after.querySelector('[data-quick-after-value]');
        // An empty value input posts no row (the save deletes it), so nothing is shown.
        const figure = isNaN(variantNet) ? NaN : afterDiscounts(quick, variantNet, mode);

        if (isNaN(figure)) {
            after.hidden = true;

            if (value) {
                value.textContent = '';
            }

            return;
        }

        if (value) {
            value.textContent = quickFigure(figure);
        }

        after.hidden = false;
    };

    // net value / adjust amount -> final (gross, BEFORE discounts) + after-discounts
    function recomputeQuickFinal(quick) {
        const finalInput = quick.querySelector('[data-quick-final]');
        const valueInput = quick.querySelector('[data-quick-value]');

        if (!finalInput || !valueInput) {
            return;
        }

        const { mode, op, target } = quickContext(quick);
        const value = parseFloat(valueInput.value);

        if (isNaN(value)) {
            finalInput.value = '';
            writeQuickAfter(quick, NaN, mode);

            return;
        }

        const variantNet = variantNetFrom(value, mode, op, target);

        finalInput.value = (variantNet * TAX).toFixed(QUICK_COEF.decimals);
        writeQuickAfter(quick, variantNet, mode);
    }

    // final (pre-discount gross) -> net value / adjust amount (the posted source)
    function recomputeQuickValue(quick) {
        const finalInput = quick.querySelector('[data-quick-final]');
        const valueInput = quick.querySelector('[data-quick-value]');

        if (!finalInput || !valueInput) {
            return;
        }

        const { mode, op, target } = quickContext(quick);
        const finalPre = parseFloat(finalInput.value);

        if (isNaN(finalPre)) {
            writeQuickAfter(quick, NaN, mode);

            return;
        }

        const variantNet = finalPre / TAX;
        let value;

        if (mode === 'price') {
            value = variantNet;
        } else if (target === 'start') {
            value = inverseOp(QUICK_COEF.baseNet, op, variantNet);
        } else {
            value = inverseOp(QUICK_COEF.baseNet * TAX, op, finalPre);
        }

        // Back-computed to the catalogue's eight places, never shortened.
        valueInput.value = value.toFixed(8);
        writeQuickAfter(quick, variantNet, mode);
    }

    document.addEventListener('input', (event) => {
        const quick = event.target.closest('.quick-adjust');

        if (!quick) {
            return;
        }

        if (event.target.matches('[data-quick-final]')) {
            recomputeQuickValue(quick);
        } else {
            recomputeQuickFinal(quick);
        }
    });

    // Initial fill: run AFTER the grid markup exists (this asset can evaluate
    // before the table is parsed, which left the finals blank on first load).
    const initQuickFinals = () => document.querySelectorAll('.quick-adjust').forEach(recomputeQuickFinal);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initQuickFinals);
    } else {
        initQuickFinals();
    }

    // DIRTY GUARD for the three editor popups (capture phase, runs before
    // bootstrap's modal toggler): Generate / Add reload the page through
    // item.reload, which re-reads the grid from the DB; unsaved inline edits
    // (quick adjust, sku, stock) would visually vanish. Same rule as the Studio.
    const GUARDED_POPUPS = ['#combinationGeneratorModal', '#itemOptionsModal', '#itemInfoModal'];

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-bs-toggle="modal"]');

        if (!trigger || !GUARDED_POPUPS.includes(trigger.getAttribute('data-bs-target')) || !isItemFormDirty()) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        guard({ popup: trigger.getAttribute('data-bs-target') });
    }, true);

    // LAZY popup bodies: fetched on FIRST open via item.fieldsPopup; the
    // item page carries zero editor markup until needed (Studio-iframe idea).
    const LAZY_POPUPS = {
        combinationGeneratorModal: 'generator',
        itemOptionsModal: 'options',
        itemInfoModal: 'info',
    };

    document.addEventListener('show.bs.modal', async (event) => {
        const type = LAZY_POPUPS[event.target.id];

        if (!type || event.target.dataset.loaded) {
            return;
        }

        const container = event.target.querySelector('[data-popup-lazy]');
        const itemId = document.querySelector('[data-field-settings]')?.dataset.itemId || '0';
        const params = new URLSearchParams();
        params.set(Joomla.getOptions('csrf.token', ''), '1');
        params.set('id', itemId);
        params.set('type', type);

        try {
            const response = await fetch('index.php?option=com_alfa&task=item.fieldsPopup&format=json', {
                method: 'POST',
                body: params,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await Alfa.refusal.read(response);

            // Refused (the page outlived the session, a right taken away): the popup says why in place of its
            // spinner; closing and reopening asks again.
            if (!json.success || !json.data?.html) {
                container.replaceChildren();
                Alfa.refusal.show(container, json.message);
            } else {
                event.target.dataset.loaded = '1';
                container.outerHTML = json.data.html;

                if (type === 'generator') {
                    updateGenerateState();
                } else if (type === 'options') {
                    updateAddOptionsState();
                } else if (type === 'info') {
                    updateAddInfoState();
                }

                // Drag the value pills to set the CREATION order: the checked values are
                // collected in document order, so a value dragged first is generated/added
                // first (its ordering follows). Bound once per field after the lazy inject.
                if (window.Sortable) {
                    event.target.querySelectorAll('[data-sortable-pills]').forEach((field) => {
                        if (field.dataset.pillSortableBound) {
                            return;
                        }

                        field.dataset.pillSortableBound = '1';
                        window.Sortable.create(field, {
                            handle: '.pill-drag',
                            draggable: '.value-pill',
                            animation: 150,
                        });
                    });

                    // Drag a WHOLE field (by its label) to set the DIMENSION order: generate()
                    // collects fields in document order, so a field dragged first becomes the
                    // first variation dimension. Locked-out (option-duty) fields stay put.
                    const fieldList = event.target.querySelector('[data-sortable-generator-fields]');

                    if (fieldList && !fieldList.dataset.fieldSortableBound) {
                        fieldList.dataset.fieldSortableBound = '1';
                        window.Sortable.create(fieldList, {
                            handle: '.tools-label',
                            draggable: '.tools-field',
                            filter: '.is-locked-out',
                            animation: 150,
                        });
                    }
                }
            }
        } catch (error) {
            // No answer at all (the network): said in place of the spinner; closing and reopening asks again.
            container.replaceChildren();
            Alfa.refusal.show(container, Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));
        }
    });

    // Options picker (generator-style, additive)
    const updateAddOptionsState = () => {
        const editor = document.querySelector('[data-options-editor]');
        const button = document.querySelector('[data-add-options]');

        if (editor && button) {
            button.disabled = !editor.querySelector('[data-add-option-value]:checked:not(:disabled)');
        }
    };

    const addOptions = async (button) => {
        const editor = document.querySelector('[data-options-editor]');
        const params = new URLSearchParams();
        params.set(Joomla.getOptions('csrf.token', ''), '1');
        params.set('id', editor.dataset.itemId);

        for (const value of editor.querySelectorAll('[data-add-option-value]:checked:not(:disabled)')) {
            params.append('values[]', value.value);
        }

        button.disabled = true;

        try {
            const response = await fetch('index.php?option=com_alfa&task=item.addOptions&format=json', {
                method: 'POST',
                body: params,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await Alfa.refusal.read(response);

            if (refused(json)) {
                // The server refused: its own words.
                if (json.message) {
                    refusedDialog(json.message, false);
                }
            } else if (json?.data?.added > 0) {
                // New rows exist: re-render through item.reload (the list rows are
                // form fields; unsaved item-form state survives the round-trip).
                reloadItemPage();

                return;
            }
        } catch (error) {
            // No answer at all (the network): said over the popup, which stays as it is.
            refusedDialog(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), false);
        }

        button.disabled = false;
        updateAddOptionsState();
    };

    // Informational picker (generator-style, additive)
    const updateAddInfoState = () => {
        const editor = document.querySelector('[data-info-editor]');
        const button = document.querySelector('[data-add-info]');

        if (editor && button) {
            button.disabled = !editor.querySelector('[data-add-info-value]:checked:not(:disabled)');
        }
    };

    const addInfo = async (button) => {
        const editor = document.querySelector('[data-info-editor]');
        const params = new URLSearchParams();
        params.set(Joomla.getOptions('csrf.token', ''), '1');
        params.set('id', editor.dataset.itemId);

        for (const value of editor.querySelectorAll('[data-add-info-value]:checked:not(:disabled)')) {
            params.append('values[]', value.value);
        }

        button.disabled = true;

        try {
            const response = await fetch('index.php?option=com_alfa&task=item.addInfoValues&format=json', {
                method: 'POST',
                body: params,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await Alfa.refusal.read(response);

            if (refused(json)) {
                // The server refused: its own words.
                if (json.message) {
                    refusedDialog(json.message, false);
                }
            } else if (json?.data?.added > 0) {
                reloadItemPage();

                return;
            }
        } catch (error) {
            // No answer at all (the network): said over the popup, which stays as it is.
            refusedDialog(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), false);
        }

        button.disabled = false;
        updateAddInfoState();
    };

    // Filter: within a field checked values OR together; across fields AND.
    const applyFilters = () => {
        const filters = tools()?.querySelector('[data-combi-filters]');

        if (!filters) {
            return;
        }

        const active = [...filters.querySelectorAll('[data-filter-select]')]
            .map((select) => [...select.selectedOptions].map((option) => option.value))
            .filter((values) => values.length);

        let visible = 0;

        for (const row of gridRows()) {
            const values = (row.dataset.values || '').split('-');
            const match = active.every((wanted) => wanted.some((value) => values.includes(value)));
            row.hidden = !match;

            if (match) {
                visible++;
            } else {
                const checkbox = row.querySelector('[data-select-row]');

                if (checkbox) {
                    checkbox.checked = false;
                }
            }
        }

        filters.querySelector('[data-filter-clear]').hidden = !active.length;
        filters.querySelector('[data-filter-empty]').hidden = visible > 0 || !active.length;
        updateBulkBar();
    };

    const selectedRows = () => gridRows().filter(
        (row) => !row.hidden && row.querySelector('[data-select-row]')?.checked,
    );

    // What the bulk Set stock said, shown once the page is drawn again: its counts as a success, the variants passed
    // over and those the save did not apply as warnings.
    const bulkStockKey = () => 'alfaBulkStock:' + (new URLSearchParams(window.location.search).get('id') || '0');
    const escapeText = (text) => { const span = document.createElement('span'); span.textContent = text; return span.innerHTML; };

    document.addEventListener('DOMContentLoaded', () => {
        const kept = sessionStorage.getItem(bulkStockKey());

        if (kept === null) {
            return;
        }

        sessionStorage.removeItem(bulkStockKey());

        const { said, passed, notApplied } = JSON.parse(kept);
        const messages = {};
        // The not applied sentences come as markup, their variant's name escaped by the server.
        const warnings = (passed ? [escapeText(passed)] : []).concat(Array.isArray(notApplied) ? notApplied : []);

        if (said) {
            messages.message = [escapeText(said)];
        }

        if (warnings.length > 0) {
            messages.warning = warnings;
        }

        Joomla.renderMessages(messages);
    });

    const setBulkStock = async (button, rows) => {
        const locations = JSON.parse(button.dataset.bulkStockLocations || '[]');
        const keeping = rows.filter((row) => row.hasAttribute('data-keeps-stock'));
        const title = Joomla.Text._('COM_ALFA_COMBI_BULK_STOCK_TITLE');

        if (locations.length === 0) {
            Alfa.alert(Joomla.Text._('COM_ALFA_COMBI_BULK_STOCK_NO_LOCATION'), { title });

            return;
        }

        if (keeping.length === 0) {
            Alfa.alert(Joomla.Text._('COM_ALFA_COMBI_BULK_STOCK_NONE_TRACKED'), { title });

            return;
        }

        const figures = await Alfa.prompt(Joomla.Text._('COM_ALFA_COMBI_BULK_STOCK_PROMPT'), {
            title,
            type: 'number',
            confirm: Joomla.Text._('COM_ALFA_COMBI_BULK_STOCK'),
            fields: locations.length === 1
                ? [{ key: String(locations[0].id), label: Joomla.Text._('COM_ALFA_ITEM_COMBINATIONS_STOCK') }]
                : locations.map((location) => ({ key: String(location.id), label: location.title })),
        });

        if (figures === null) {
            return;
        }

        if (Object.values(figures).every((figure) => String(figure).trim() === '')) {
            Alfa.alert(Joomla.Text._('COM_ALFA_COMBI_BULK_STOCK_EMPTY'), { title });

            return;
        }

        const params = new URLSearchParams();
        params.set(Joomla.getOptions('csrf.token', ''), '1');
        params.set('id', new URLSearchParams(window.location.search).get('id') || '0');
        rows.forEach((row) => params.append('ids[]', row.dataset.combinationId));
        Object.entries(figures).forEach(([locationId, figure]) => params.set('stock[' + locationId + ']', String(figure).trim()));

        try {
            const response = await fetch('index.php?option=com_alfa&task=item.bulkStock&format=json', {
                method: 'POST',
                body: params,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            // An answer that cannot be read (a server error's page) is a refusal with its own sentence.
            const json = await Alfa.refusal.read(response);

            if (refused(json)) {
                refusedDialog(json.message || '', !!json.data && json.data.markup === true);

                return;
            }

            const answer = json.data || {};
            const notApplied = Array.isArray(answer.notApplied) ? answer.notApplied : [];

            // Nothing set: said here, with why, and the page stays as it is.
            if (!(answer.variants > 0)) {
                Alfa.alert([answer.said ? escapeText(answer.said) : '', answer.passed ? escapeText(answer.passed) : ''].concat(notApplied), { title, html: true });

                return;
            }

            sessionStorage.setItem(bulkStockKey(), JSON.stringify({ said: answer.said, passed: answer.passed, notApplied }));
            reloadItemPage();
        } catch (error) {
            // No answer at all (the network): said in Alfa's dialog, never the browser's own words.
            Alfa.alert(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), { title });
        }
    };

    const updateBulkBar = () => {
        const trigger = document.querySelector('[data-bulk-trigger]');

        if (!trigger) {
            return;
        }

        const count = selectedRows().length;
        const badge = trigger.querySelector('[data-bulk-count]');
        trigger.disabled = count === 0;
        badge.hidden = count === 0;
        badge.textContent = String(count);
    };

    document.addEventListener('change', (event) => {
        if (event.target.closest('[data-generator]')) {
            updateGenerateState();

            return;
        }

        if (event.target.closest('[data-options-editor]')) {
            updateAddOptionsState();

            return;
        }

        if (event.target.closest('[data-info-editor]')) {
            updateAddInfoState();

            return;
        }

        if (event.target.closest('[data-combi-filters]')) {
            applyFilters();

            return;
        }

        if (event.target.matches('[data-select-all]')) {
            for (const row of gridRows()) {
                if (!row.hidden) {
                    const checkbox = row.querySelector('[data-select-row]');

                    if (checkbox) {
                        checkbox.checked = event.target.checked;
                    }
                }
            }

            updateBulkBar();

            return;
        }

        if (event.target.matches('[data-select-row]')) {
            updateBulkBar();
        }
    });

    // A row's state as its published button draws it (Joomla's green check or grey cross, its tip naming what a click
    // does) over the field the row posts; the change is announced as a typed one is, so the form knows it.
    const setRowState = (row, published) => {
        const field = row?.querySelector('[data-published-value]');
        const button = row?.querySelector('[data-published-toggle]');

        if (!field || !button) {
            return;
        }

        field.value = published ? '1' : '0';
        field.dispatchEvent(new Event('change', { bubbles: true }));
        button.setAttribute('aria-pressed', published ? 'true' : 'false');
        button.title = published ? button.dataset.titleOn : button.dataset.titleOff;

        const icon = button.querySelector('[aria-hidden="true"]');

        if (icon) {
            icon.className = published ? 'icon-publish' : 'icon-unpublish';
        }
    };

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-generate]')) {
            generate();

            return;
        }

        // "Show only": reveal/hide the grid filter panel from the header.
        const filterToggle = event.target.closest('[data-combi-filter-toggle]');

        if (filterToggle) {
            const panel = document.querySelector('[data-combi-filters]');

            if (panel) {
                const open = panel.hidden;
                panel.hidden = !open;
                filterToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                filterToggle.classList.toggle('active', open);
            }

            return;
        }

        const addInfoButton = event.target.closest('[data-add-info]');

        if (addInfoButton) {
            addInfo(addInfoButton);

            return;
        }

        // Informational removal: deferred like options/variants.
        const infoRemove = event.target.closest('[data-info-remove]');

        if (infoRemove) {
            const infoItem = infoRemove.closest('[data-info-item]');
            const deleted = document.getElementById('deleted-info-value-ids');

            if (deleted) {
                deleted.value = deleted.value
                    ? deleted.value + ',' + infoItem.dataset.infoItem
                    : infoItem.dataset.infoItem;
            }

            infoItem.remove();

            const panel = document.querySelector('[data-info-panel]');

            if (panel && !panel.querySelector('[data-info-item]')) {
                panel.querySelector('[data-info-empty]').hidden = false;
            }

            return;
        }

        const addButton = event.target.closest('[data-add-options]');

        if (addButton) {
            addOptions(addButton);

            return;
        }

        // Option removal: deferred like the variants grid; the id lands in the
        // hidden deleted-ids input, the row leaves the DOM, the hard delete
        // happens on item save.
        const optionRemove = event.target.closest('[data-option-remove]');

        if (optionRemove) {
            const optionItem = optionRemove.closest('[data-option-item]');
            const deleted = document.getElementById('deleted-option-value-ids');

            if (deleted) {
                deleted.value = deleted.value
                    ? deleted.value + ',' + optionItem.dataset.optionItem
                    : optionItem.dataset.optionItem;
            }

            optionItem.remove();

            const panel = document.querySelector('[data-options-panel]');

            if (panel && !panel.querySelector('[data-option-item]')) {
                panel.querySelector('[data-options-empty]').hidden = false;
            }

            return;
        }

        if (event.target.closest('[data-filter-clear]')) {
            for (const fancy of tools()?.querySelectorAll('[data-combi-filters] joomla-field-fancy-select') || []) {
                fancy.choicesInstance?.removeActiveItems();
            }

            for (const select of tools()?.querySelectorAll('[data-filter-select]') || []) {
                for (const option of select.options) {
                    option.selected = false;
                }
            }

            applyFilters();

            return;
        }

        // A variant's published button turns its state; the bulk menu sets the selected variants'.
        const stateToggle = event.target.closest('[data-published-toggle]');

        if (stateToggle) {
            setRowState(stateToggle.closest('tr'), stateToggle.getAttribute('aria-pressed') !== 'true');

            return;
        }

        const bulkState = event.target.closest('[data-bulk-state]');

        if (bulkState) {
            for (const row of selectedRows()) {
                setRowState(row, bulkState.dataset.bulkState === '1');
            }

            return;
        }

        // The stock asked in the administrator's own popup, a box for each enabled stock location (one, labelled
        // plainly, on a shop with one), then set at once for the selected variants that keep stock through the stock
        // ledger (item.bulkStock), as the variant's Edit window sets it; the page is drawn again with the outcome.
        // Cancelling changes nothing, and nothing is ever passed over unsaid.
        const bulkStock = event.target.closest('[data-bulk-stock]');

        if (bulkStock) {
            setBulkStock(bulkStock, selectedRows());

            return;
        }

        if (event.target.closest('[data-bulk-delete]')) {
            const rows = selectedRows();

            if (!rows.length) {
                return;
            }

            // Asked in the administrator's own popup, then checked as one row's delete is: the rows nothing holds
            // back leave the grid, the hard delete happens on item save.
            Alfa.confirm(Joomla.Text._('COM_ALFA_COMBI_BULK_DELETE_CONFIRM').replace('%d', String(rows.length)), {
                title: Joomla.Text._('COM_ALFA_COMBI_BULK_DELETE_TITLE'),
                confirm: Joomla.Text._('JACTION_DELETE'),
                icon: 'icon-trash',
            }).then((yes) => {
                if (yes) {
                    deleteRows(rows, null);
                }
            });
        }
    });

    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin || !event.data
                || (event.data.messageType !== 'alfa:combination-action'
                        && event.data.messageType !== 'alfa:combination-dirty')) {
            return;
        }

        if (event.data.messageType === 'alfa:combination-dirty') {
            studioDirty = true;

            return;
        }

        if (event.data.saved) {
            // Fresh DB state exists: re-render the parent when the dialog closes.
            pendingReload = true;
            studioDirty = false;
        }

        if (event.data.shouldClose) {
            close();
        }
    });
})();

/*
 * Per-field visibility (ShowOn) popup: independent of the combinations
 * logic above. The shared #itemVisibilityModal is reused for every field:
 * on open it lazily fetches that field's builder (item.fieldsPopup
 * type=visibility) and on Save posts the canonical rule (item.saveVisibility).
 * Mirrors the options/generator AJAX pattern; zero plugin dispatch.
 */
(function () {
    'use strict';

    // A refusal in either of the shapes Joomla answers one: JsonResponse of an exception the endpoint caught (success
    // false and its message), or the error page of a JSON request for one it did not, such as a 403 (error true, code,
    // message).
    const refused = (json) => !!json && (json.success === false || json.error === true);

    const token = () => Joomla.getOptions('csrf.token', '');
    const spinner = '<div class="text-center p-4"><span class="spinner-border" role="status" aria-hidden="true"></span></div>';
    const itemId = () => document.querySelector('[data-field-settings]')?.dataset.itemId || '0';
    let current = null;

    // ONE delegated listener, robust to load timing (the script is NOT deferred,
    // so the modal may not exist at parse time). The modal/body are looked up at
    // CLICK time, when the DOM is in place, never captured at load.
    document.addEventListener('click', async (event) => {
        const open = event.target.closest('[data-showon-open]');

        if (open) {
            const modal = document.getElementById('itemVisibilityModal');

            if (!modal) {
                return;
            }

            const body = modal.querySelector('[data-showon-body]');
            current = { fieldId: open.dataset.fieldId, button: open };
            body.innerHTML = spinner;
            bootstrap.Modal.getOrCreateInstance(modal).show();

            const params = new URLSearchParams();
            params.set(token(), '1');
            params.set('id', itemId());
            params.set('type', 'visibility');
            params.set('field_id', current.fieldId);

            try {
                const response = await fetch('index.php?option=com_alfa&task=item.fieldsPopup&format=json', {
                    method: 'POST',
                    body: params,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                const json = await Alfa.refusal.read(response);

                // Refused (the page outlived the session, a right taken away): the popup says why in place of its
                // spinner.
                if (!json.success || !json.data?.html) {
                    body.replaceChildren();
                    Alfa.refusal.show(body, json.message);
                } else {
                    body.innerHTML = json.data.html;
                    const aso = body.querySelector('.aso[data-config]');

                    if (aso && window.Alfa?.ShowonBuilder) {
                        window.Alfa.ShowonBuilder.init(aso);
                    }
                }
            } catch (error) {
                // No answer at all (the network): said in place of the spinner; closing and reopening asks again.
                body.replaceChildren();
                Alfa.refusal.show(body, Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'));
            }

            return;
        }

        const save = event.target.closest('[data-showon-save]');

        if (!save || !current) {
            return;
        }

        const modal = document.getElementById('itemVisibilityModal');
        const body = modal ? modal.querySelector('[data-showon-body]') : null;
        const store = body ? body.querySelector('[data-visibility-editor] [data-aso-store]') : null;
        const rule = store ? store.value : '';

        const params = new URLSearchParams();
        params.set(token(), '1');
        params.set('id', itemId());
        params.set('field_id', current.fieldId);
        params.set('showon', rule);

        save.disabled = true;

        try {
            const response = await fetch('index.php?option=com_alfa&task=item.saveVisibility&format=json', {
                method: 'POST',
                body: params,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await Alfa.refusal.read(response);

            if (refused(json)) {
                // The server refused: its own words; the dialog stays open.
                if (json.message) {
                    Alfa.refused(json.message, false);
                }
            } else if (json?.data?.saved !== undefined) {
                // Swap the inline control in place from the server's authoritative state +
                // human summary (no reload, no JS re-implementation of the wording).
                const control = current.button.closest('[data-showon-control]');

                if (control) {
                    const state = json.data.state || 'none';
                    const summary = json.data.summary || '';
                    const badge = control.querySelector('[data-showon-badge]');
                    const sum = control.querySelector('[data-showon-summary]');
                    const label = control.querySelector('[data-showon-edit-label]');

                    control.dataset.showonState = state;

                    if (badge) {
                        badge.textContent = state === 'set'
                            ? Joomla.Text._('COM_ALFA_SHOWON_BADGE_CUSTOM')
                            : (state === 'inherited'
                                ? Joomla.Text._('COM_ALFA_SHOWON_BADGE_GLOBAL')
                                : (state === 'invalid' ? Joomla.Text._('COM_ALFA_SHOWON_BADGE_INVALID') : ''));
                    }

                    if (sum) {
                        sum.textContent = summary || Joomla.Text._('COM_ALFA_SHOWON_ALWAYS');
                    }

                    if (label) {
                        label.textContent = Joomla.Text._(state === 'none' ? 'COM_ALFA_SHOWON_SET' : 'COM_ALFA_SHOWON_EDIT');
                    }
                }

                if (modal) {
                    bootstrap.Modal.getOrCreateInstance(modal).hide();
                }
            }
        } catch (error) {
            // No answer at all (the network): said over the popup, which stays open so the user can retry.
            Alfa.refused(Joomla.Text._('COM_ALFA_ANSWER_UNREADABLE'), false);
        } finally {
            save.disabled = false;
        }
    });

    // A field of the variant's own in the Studio, given back to the product: its control is emptied (a select or the
    // radio buttons to their first choice, As the product; a box or an editor to nothing in every language), which
    // its Save stores as no value of its own. Its note goes, and its tab's count drops by what it held.
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-own-clear]');
        const holder = button ? button.closest('[data-own-value]') : null;

        if (!holder) {
            return;
        }

        holder.querySelectorAll('select').forEach((select) => { select.selectedIndex = 0; });
        holder.querySelectorAll('input[type="radio"]').forEach((radio, index) => { radio.checked = index === 0; });
        holder.querySelectorAll('input[type="text"], input[type="number"], textarea').forEach((box) => {
            const editor = window.Joomla && Joomla.editors && Joomla.editors.instances ? Joomla.editors.instances[box.id] : null;

            if (editor) {
                editor.setValue('');
            } else {
                box.value = '';
            }
        });
        holder.querySelector('input, select, textarea')?.dispatchEvent(new Event('change', { bubbles: true }));

        const tab = button.dataset.ownTab || '';
        const weight = Number(button.dataset.ownWeight || 1);

        button.closest('[data-own-note]')?.remove();

        if (tab) {
            document.querySelectorAll('[data-own-count="' + tab + '"]').forEach((badge) => {
                const left = Number(badge.textContent) - weight;

                badge.textContent = String(left);
                badge.hidden = left <= 0;
            });
        }
    });

    // The variant's shipping and payment lists in the Studio: each methods select shows while the chosen methods are
    // its choice.
    document.addEventListener('change', (event) => {
        const scope = event.target.closest('[data-studio-methods-scope]');

        if (!scope) {
            return;
        }

        const only = scope.closest('[data-studio-methods]')?.querySelector('[data-studio-methods-only]');

        if (only) {
            only.hidden = scope.value !== 'only';
        }
    });
})();

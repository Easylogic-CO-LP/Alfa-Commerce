/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The pages of the Alfa Commerce editor window (EditorWindow): every choice made on them is written into the line
 * "Will put in the text:", exactly as Insert puts it, and Insert sends it to the editor, which puts it where the
 * cursor is and closes the window (Joomla's content-select message, as Joomla's own buttons send it).
 *
 *   Products     each product and each of its combinations has Link and Card, radios of one group, so one pick at a
 *                time. Link: a plain link to the product's page, from the Link panel (the words, required, start as
 *                the words selected in the editor, else the name; a title; a new tab), a combination's with its
 *                values in the address (sel[5]=12, the choice the product page opens on). Card: the ticks Picture,
 *                Name, SKU, Price, Button and Links to the product; all ticked the shop's card, {aitem 12} or
 *                {aitem 12 variant=17}; fewer only the parts ticked, {aitem 12 show=image,name variant=17}, and
 *                link=0 when Links to the product is unticked.
 *   Categories   the ticked categories, in the order ticked, shown as Show says: Card {acategory 31,32},
 *                Subcategories {acategory 30,40 show=children}, Products {acategory 31 show=products},
 *                Path {acategory 31 show=path}, or Link, a plain link to the category's page. Picture (image=1) and
 *                Product count (count=1) are for the cards; How many (count=4), the sort (order=price) and Link after
 *                them (link=0 when No) for the products. Products, Path and Link take one category: while one of them
 *                is chosen a tick replaces the one before. "All products" ({acategory all show=products}) takes
 *                Products, and Link where the shop has a page of all its products. On the Filters page the choices a
 *                shopper has on the category's page are written into the variable (manufacturer=3,7 price_max=50
 *                field5=12,13) or into the link's address (filter[manufacturer][]=3, as the category's page reads its
 *                address).
 *   Manufacturers  the ticked manufacturers, in the order ticked, shown as Show says: Card {amanufacturer 3,5},
 *                Logo and Name unticked logo=0 and name=0; Products {amanufacturer 3 show=products}, with How many,
 *                the sort and Link after them as a category's, and on the Filters page the choices a shopper has on
 *                the list of its products (on_sale=1 field5=12); or Link, a plain link to the manufacturer's page,
 *                which reads no filter. Products and Link take one manufacturer: while one of them is chosen a tick
 *                replaces the one before.
 *   Fields       the field chosen on its row, as Show says: {afield 3}, show=value, show=label, item=12 (each row
 *                carries its three variables, made by the page).
 *
 * Every pick opens its settings in the one bar at the foot of the page (editorwindow.bar), above the line and Insert:
 * the panels the pick takes are shown there, the others hidden, and the list above keeps its place. The categories or
 * the manufacturers ticked show as chips whose x unticks them, and a show of one of them, or a tick under it, that
 * unticks others says which under the chips; a yes or no option is Joomla's switcher, two radios marked
 * data-ew-switch.
 *
 * What a page cannot keep itself is kept in the browser's session storage, under "alfa-editor-window:" and the
 * editor's id, while the window is open: the words selected in the editor (written by editor-button.js as the window
 * opens) and the Categories and the Manufacturers tabs' ticks and choices, each tab's apart, so a search, another
 * page of the list or the Filters page keeps them. The composing functions are pure, and window.AlfaEditorWindow offers them to the window's own tests.
 */
((window, document) => {
    'use strict';

    /** The parts a product's Parts can show, in the order the variable lists them. */
    const PARTS = ['image', 'name', 'sku', 'price', 'button'];

    /** The shows of a category that take one category. */
    const ONE_CATEGORY = ['products', 'path', 'link'];

    /** The shows of a category drawn as cards, which take Picture and Number of products. */
    const CARDS = ['card', 'children'];

    /** The shows of a manufacturer that take one manufacturer. */
    const ONE_MANUFACTURER = ['products', 'link'];

    /** Text for an HTML attribute or element: & < > " and ' written as entities. */
    const escape = (text) => String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    /**
     * A plain link, every part escaped: its address, its title when one is given, target="_blank" rel="noopener" for
     * a new tab. '' when the words or the address are missing.
     */
    const link = (href, words, title, blank) => {
        const text = String(words || '').trim();
        const hint = String(title || '').trim();

        if (text === '' || !href) {
            return '';
        }

        return '<a href="' + escape(href) + '"'
            + (hint !== '' ? ' title="' + escape(hint) + '"' : '')
            + (blank ? ' target="_blank" rel="noopener"' : '')
            + '>' + escape(text) + '</a>';
    };

    /** A product's card, or a variant's. */
    const card = (itemId, variantId) => '{aitem ' + Number(itemId) + (Number(variantId) > 0 ? ' variant=' + Number(variantId) : '') + '}';

    /** A product's parts, in the variable's order; '' when none is ticked. */
    const parts = (itemId, chosen, variantId, linked) => {
        const show = PARTS.filter((part) => chosen.includes(part));

        if (show.length === 0) {
            return '';
        }

        return '{aitem ' + Number(itemId) + ' show=' + show.join(',')
            + (Number(variantId) > 0 ? ' variant=' + Number(variantId) : '')
            + (linked ? '' : ' link=0') + '}';
    };

    /**
     * What a product's or a combination's Card puts, from its ticks: every part ticked and linked to the product, the
     * shop's card, {aitem 12} or {aitem 12 variant=17}; else the parts ticked, as parts() writes them. '' with none.
     */
    const productCard = (itemId, chosen, variantId, linked) => (PARTS.every((part) => chosen.includes(part)) && linked
        ? card(itemId, variantId)
        : parts(itemId, chosen, variantId, linked));

    /**
     * The address of a product's page opened on one of its combinations: the product's address with the combination's
     * value of each field, sel[5]=12, as the product page reads its choice from its address. The fields in the order of
     * their numbers, the same address for the same combination.
     */
    const variantAddress = (href, selection = {}) => String(href || '') + Object.keys(selection)
        .map(Number)
        .filter((fieldId) => fieldId > 0 && Number(selection[fieldId]) > 0)
        .sort((a, b) => a - b)
        .map((fieldId) => '&sel[' + fieldId + ']=' + Number(selection[fieldId]))
        .join('');

    /** The filters as the variable writes them: each name once, its values joined by commas, in the order given. */
    const filterWords = (filters) => {
        const groups = new Map();

        filters.forEach(({ name, value }) => {
            if (!groups.has(name)) {
                groups.set(name, []);
            }

            groups.get(name).push(String(value));
        });

        let words = '';

        groups.forEach((values, name) => {
            words += ' ' + name + '=' + values.join(',');
        });

        return words;
    };

    /**
     * The words of a products grid after its filters, the same for a category's and a manufacturer's: filters, number
     * (how many: count=4), order (a sort's word: order=price) and link (false: no link after the products, link=0).
     */
    const gridWords = (choices) => filterWords(choices.filters || [])
        + (Number(choices.number) > 0 ? ' count=' + Number(choices.number) : '')
        + (choices.order ? ' order=' + choices.order : '')
        + (choices.link === false ? ' link=0' : '');

    /**
     * The category variable: ids (numbers, or 'all'), the show, and its choices: image and count (booleans) for the
     * cards; filters, number (how many), order (a sort's word) and link (false: no link to the page after the products,
     * link=0) for the products. A show of one category takes the first id. '' with no id.
     */
    const categoryVariable = (ids, show, choices = {}) => {
        if (ids.length === 0) {
            return '';
        }

        const named = ONE_CATEGORY.includes(show) || ids[0] === 'all' ? [ids[0]] : ids;
        let variable = '{acategory ' + named.join(',') + (show !== 'card' ? ' show=' + show : '');

        if (CARDS.includes(show)) {
            variable += (choices.image ? ' image=1' : '') + (choices.count ? ' count=1' : '');
        }

        if (show === 'products') {
            variable += gridWords(choices);
        }

        return variable + '}';
    };

    /**
     * The address of a category's page ('all' for the page of all products) with the filters and the sort, the keys
     * exactly as the page reads them from its address.
     */
    const categoryAddress = (categoryId, filters = [], ordering = '') => {
        let address = 'index.php?option=com_alfa&view=items' + (categoryId === 'all' ? '' : '&category_id=' + Number(categoryId));

        filters.forEach(({ param, value }) => {
            address += '&' + param + '=' + encodeURIComponent(String(value));
        });

        return address + (ordering ? '&list[fullordering]=' + encodeURIComponent(ordering) : '');
    };

    /**
     * The manufacturer variable: ids (numbers), the show (card or products), and its choices: logo and name (false:
     * left out of the cards, logo=0 name=0) for the cards; filters, number, order and link for the products, as a
     * category's. The products take the first id. '' with no id, and for cards with neither logo nor name.
     */
    const manufacturerVariable = (ids, show, choices = {}) => {
        if (ids.length === 0) {
            return '';
        }

        if (show === 'products') {
            return '{amanufacturer ' + Number(ids[0]) + ' show=products' + gridWords(choices) + '}';
        }

        if (choices.logo === false && choices.name === false) {
            return '';
        }

        return '{amanufacturer ' + ids.map(Number).join(',')
            + (choices.logo === false ? ' logo=0' : '') + (choices.name === false ? ' name=0' : '') + '}';
    };

    /** The address of a manufacturer's page. It reads no filter, so it carries none. */
    const manufacturerAddress = (manufacturerId) => 'index.php?option=com_alfa&view=manufacturer&id=' + Number(manufacturerId);

    /** The filters set in a Filters part: each input marked data-ew-filter, a ticked box or a number of 0 or more. */
    const readFilters = (box) => {
        const filters = [];

        if (!box) {
            return filters;
        }

        box.querySelectorAll('[data-ew-filter]').forEach((input) => {
            const value = String(input.value || '').trim();
            const set = input.type === 'checkbox' ? input.checked : value !== '' && Number.isFinite(Number(value)) && Number(value) >= 0;

            if (set && !input.disabled) {
                filters.push({ name: input.getAttribute('data-ew-filter'), param: input.getAttribute('data-ew-param'), value });
            }
        });

        return filters;
    };

    window.AlfaEditorWindow = Object.freeze({
        escape, link, card, parts, productCard, variantAddress, filterWords, categoryVariable, categoryAddress, readFilters, manufacturerVariable, manufacturerAddress,
    });

    const root = document.querySelector('[data-ew]');

    if (!root) {
        return;
    }

    const text = (key, name) => String(window.Joomla && window.Joomla.Text ? window.Joomla.Text._('COM_ALFA_EDITOR_WINDOW_' + key) : key)
        .replace('%s', name || '');
    const storeKey = 'alfa-editor-window:' + (root.getAttribute('data-ew-editor') || '');
    let state;

    try {
        state = JSON.parse(window.sessionStorage.getItem(storeKey) || '{}') || {};
    } catch (error) {
        state = {};
    }

    const save = () => {
        try {
            window.sessionStorage.setItem(storeKey, JSON.stringify(state));
        } catch (error) {
            // A browser that keeps nothing: the choices last as long as the page.
        }
    };

    const will = root.querySelector('[data-ew-will]');
    const insert = root.querySelector('[data-ew-insert]');
    const settings = root.querySelector('[data-ew-settings]');
    const panels = root.querySelectorAll('[data-ew-panel]');
    const panel = (name) => root.querySelector('[data-ew-panel="' + name + '"]');
    const linkPanel = panel('link');
    const words = root.querySelector('[data-ew-link="words"]');
    const title = root.querySelector('[data-ew-link="title"]');
    let output = '';
    let compose = () => ['', 'NOTHING_YET'];
    let linkFor = '';

    /** A yes or no option (Joomla's switcher): whether Yes is chosen, and choosing it. */
    const switchOn = (name) => {
        const yes = root.querySelector('[data-ew-switch="' + name + '"][value="1"]');

        return Boolean(yes && yes.checked);
    };
    const setSwitch = (name, on) => {
        root.querySelectorAll('[data-ew-switch="' + name + '"]').forEach((radio) => {
            radio.checked = (radio.value === '1') === on;
            radio.classList.toggle('active', radio.checked);
        });
    };

    /** Write what Insert will put, or why nothing yet. */
    const render = () => {
        const [made, why] = compose();

        output = made;
        will.textContent = made !== '' ? made : text(why);
        will.classList.toggle('text-muted', made === '');
        insert.disabled = made === '';
    };

    /** The settings of a pick: its panels shown in the bar, the others hidden; the first one's heading. */
    const showPanels = (shown, heading = '') => {
        panels.forEach((each) => {
            each.hidden = !shown.includes(each);
        });

        if (settings) {
            settings.hidden = shown.length === 0;
        }

        const titled = shown[0] ? shown[0].querySelector('[data-ew-panel-title]') : null;

        if (titled) {
            titled.textContent = heading;
        }
    };

    /** The Link panel for a target: its words start again as the selected words, else the name, when it changes. */
    const linkPanelFor = (key, name) => {
        if (key !== linkFor) {
            linkFor = key;
            words.value = String(state.selection || '') || name;
        }

        if (linkPanel) {
            linkPanel.querySelector('[data-ew-panel-title]').textContent = text('LINK_TO', name);
        }

        return linkPanel;
    };

    const linkOf = (href) => [link(href, words.value, title.value, switchOn('blank')), 'LINK_WORDS_MISSING'];

    insert.addEventListener('click', () => {
        if (output !== '') {
            window.parent.postMessage({ messageType: 'joomla:content-select', html: output }, window.location.origin);
        }
    });

    root.addEventListener('input', render);
    root.addEventListener('change', render);

    // The Fields tab: the field chosen on its row, put as Show says.
    const fieldPanel = panel('field');

    root.querySelectorAll('[data-ew-field-pick]').forEach((radio) => radio.addEventListener('change', () => {
        const row = radio.closest('[data-ew-field]');
        let outputs = {};

        try {
            outputs = JSON.parse(row.getAttribute('data-ew-outputs') || '{}') || {};
        } catch (error) {
            outputs = {};
        }

        showPanels([fieldPanel], text('PUT_OF', row.getAttribute('data-ew-name') || ''));
        compose = () => {
            const show = root.querySelector('[data-ew-field-show]:checked');

            return [String(outputs[show ? show.value : 'both'] || ''), 'NOTHING_YET'];
        };
        render();
    }));

    // The Products tab: Link or Card on a product or on one of its combinations.
    const cardPanel = panel('card');

    root.querySelectorAll('[data-ew-product] [data-ew-action]').forEach((radio) => radio.addEventListener('change', () => {
        const row = radio.closest('[data-ew-product]');
        const combination = radio.closest('[data-ew-combination]');
        const id = Number(row.getAttribute('data-ew-id'));
        const variantId = combination ? Number(combination.getAttribute('data-ew-variant')) : 0;
        const name = (combination || row).getAttribute('data-ew-name') || '';
        let selection = {};

        if (combination) {
            try {
                selection = JSON.parse(combination.getAttribute('data-ew-selection') || '{}') || {};
            } catch (error) {
                selection = {};
            }
        }

        if (radio.value === 'link') {
            const href = variantAddress(row.getAttribute('data-ew-href') || '', selection);

            showPanels([linkPanelFor('product:' + id + ':' + variantId, name)], text('LINK_TO', name));
            compose = () => linkOf(href);
        } else {
            showPanels([cardPanel], text('CARD_OF', name));
            compose = () => [
                productCard(
                    id,
                    Array.from(cardPanel.querySelectorAll('[data-ew-part]:checked')).map((box) => box.getAttribute('data-ew-part')),
                    variantId,
                    cardPanel.querySelector('[data-ew-part-link]').checked,
                ),
                'PARTS_NONE',
            ];
        }

        render();
    }));

    /**
     * The ticked ones as chips, in the order ticked, each with its x to untick it (Remove <name> for screen readers).
     */
    const chips = (holder, entries, untick) => {
        if (!holder) {
            return;
        }

        holder.replaceChildren(...entries.map((entry) => {
            const chip = document.createElement('span');
            const close = document.createElement('button');

            chip.className = 'badge text-bg-light border ew-chip';
            chip.setAttribute('data-bs-theme', 'light');
            chip.append(document.createTextNode(entry.name));
            close.type = 'button';
            close.className = 'btn-close btn-close-sm';
            close.setAttribute('aria-label', text('REMOVE', entry.name));
            close.setAttribute('data-ew-remove', String(entry.id));
            close.addEventListener('click', () => untick(String(entry.id)));
            chip.append(close);

            return chip;
        }));
    };

    /**
     * The line under the chips when a show of one category or manufacturer, or a new tick under it, unticked others:
     * which ones, so nothing goes silently. Empty: no line.
     */
    const dropped = (holder, before, after, key) => {
        if (!holder) {
            return;
        }

        const kept = after.map((entry) => String(entry.id));
        const gone = before.filter((entry) => !kept.includes(String(entry.id))).map((entry) => entry.name);

        holder.textContent = gone.length > 0 ? text(key, gone.join(', ')) : '';
        holder.hidden = gone.length === 0;
    };

    /** The shared choices of the Categories and the Manufacturers tabs: what a show takes, kept in one place. */
    const choiceParts = () => ({
        option: (name) => root.querySelector('[data-ew-option="' + name + '"]'),
        number: root.querySelector('[data-ew-number]'),
        order: root.querySelector('[data-ew-order]'),
        ticked: root.querySelector('[data-ew-ticked]'),
        dropped: root.querySelector('[data-ew-dropped]'),
        filtersGo: root.querySelector('[data-ew-filters-go]'),
        filtersBox: root.querySelector('[data-ew-filters]'),
        shows: root.querySelectorAll('[data-ew-show]'),
        choices: panel('choices'),
    });

    /** What a show takes, shown for it alone; the number, the sort and Link after them as kept. */
    const showFor = (parts, kept, show) => {
        root.querySelectorAll('[data-ew-for-show]').forEach((part) => {
            part.hidden = !part.getAttribute('data-ew-for-show').split(' ').includes(show);
        });

        if (parts.number) {
            parts.number.value = kept.number || '';
        }

        if (parts.order) {
            parts.order.value = kept.order || '';
        }

        setSwitch('link', kept.link !== false);
    };

    /** The number, the sort and Link after them, kept as they change. */
    const keepGrid = (parts, kept) => {
        if (parts.number) {
            parts.number.addEventListener('input', () => {
                const value = Math.floor(Number(parts.number.value));

                kept.number = Number.isFinite(value) && value > 0 ? Math.min(value, Number(parts.number.max) || value) : '';
                save();
            });
        }

        if (parts.order) {
            parts.order.addEventListener('change', () => {
                kept.order = parts.order.value;
                save();
            });
        }

        root.querySelectorAll('[data-ew-switch="link"]').forEach((radio) => radio.addEventListener('change', () => {
            kept.link = switchOn('link');
            setSwitch('link', kept.link);
            save();
        }));
    };

    // The Categories tab, and its Filters page.
    const boxes = root.querySelectorAll('[data-ew-category]');
    const filtersFor = root.getAttribute('data-ew-filters-for');

    if (boxes.length > 0 || filtersFor) {
        const allLink = root.getAttribute('data-ew-all-link') === '1';
        const parts = choiceParts();
        const allowed = (show) => {
            const first = (state.categories || [])[0];

            if (filtersFor) {
                return show === 'products' || (show === 'link' && (filtersFor !== 'all' || allLink));
            }

            return !first || first.id !== 'all' || show === 'products' || (show === 'link' && allLink);
        };

        state.categories = Array.isArray(state.categories) ? state.categories : [];
        state.show = state.show || 'card';

        if (filtersFor) {
            state.categories = [{ id: filtersFor, name: root.getAttribute('data-ew-filters-name') || '', filters: '' }];
        }

        // A show the ticks cannot take falls back to the one they can, and a show of one category keeps the first tick,
        // saying which were unticked.
        const settle = () => {
            if (!allowed(state.show)) {
                state.show = 'products';
            }

            if (ONE_CATEGORY.includes(state.show) && state.categories.length > 1) {
                const before = state.categories;

                state.categories = state.categories.slice(0, 1);
                dropped(parts.dropped, before, state.categories, 'ONE_CATEGORY_ONLY');
            }

            save();
        };

        const untick = (id) => {
            dropped(parts.dropped, [], [], '');
            state.categories = state.categories.filter((each) => String(each.id) !== id);
            sync();
        };

        const sync = () => {
            settle();

            const ids = state.categories.map((entry) => String(entry.id));
            const first = state.categories[0];
            const one = first && (ONE_CATEGORY.includes(state.show) || first.id === 'all');

            boxes.forEach((box) => {
                box.checked = ids.includes(box.value);
            });
            parts.shows.forEach((radio) => {
                radio.checked = radio.value === state.show;
                radio.disabled = !allowed(radio.value);
            });
            ['image', 'count'].forEach((name) => {
                const box = parts.option(name);

                if (box) {
                    box.checked = Boolean(state[name]);
                }
            });
            showFor(parts, state, state.show);
            chips(parts.ticked, state.categories, untick);

            if (parts.filtersGo) {
                parts.filtersGo.hidden = !one || !['products', 'link'].includes(state.show) || !first.filters;
                parts.filtersGo.href = first && first.filters ? first.filters : '#';
            }

            if (!first) {
                showPanels([]);
            } else if (state.show === 'link') {
                showPanels([parts.choices, linkPanelFor('category:' + first.id, first.name)]);
            } else {
                showPanels([parts.choices]);
            }

            render();
        };

        compose = () => {
            const ids = state.categories.map((entry) => entry.id);

            if (ids.length === 0) {
                return ['', 'TICK_ONE'];
            }

            const filters = readFilters(parts.filtersBox);
            const chosen = parts.order ? parts.order.options[parts.order.selectedIndex] : null;

            if (state.show === 'link') {
                return linkOf(categoryAddress(ids[0], filters, parts.filtersBox && chosen ? chosen.getAttribute('data-ew-ordering') || '' : ''));
            }

            return [categoryVariable(ids, state.show, {
                image: state.image, count: state.count, filters, number: state.number, order: state.order, link: state.link !== false,
            }), 'TICK_ONE'];
        };

        boxes.forEach((box) => box.addEventListener('change', () => {
            const entry = { id: box.value, name: box.getAttribute('data-ew-name') || '', filters: box.getAttribute('data-ew-filters-address') || '' };
            const others = state.categories.filter((each) => String(each.id) !== box.value);
            const before = state.categories;

            if (!box.checked) {
                state.categories = others;
            } else if (entry.id === 'all' || ONE_CATEGORY.includes(state.show)) {
                state.categories = [entry];
            } else {
                state.categories = others.filter((each) => each.id !== 'all').concat([entry]);
            }

            // A tick that replaced others says so: All products goes alone, a show of one category takes one.
            dropped(parts.dropped, box.checked ? before : [], state.categories, entry.id === 'all' || before.some((each) => each.id === 'all') ? 'ALL_ALONE' : 'ONE_CATEGORY_ONLY');
            sync();
        }));
        parts.shows.forEach((radio) => radio.addEventListener('change', () => {
            dropped(parts.dropped, [], [], '');
            state.show = radio.value;
            sync();
        }));
        ['image', 'count'].forEach((name) => {
            const box = parts.option(name);

            if (box) {
                box.addEventListener('change', () => {
                    state[name] = box.checked;
                    save();
                });
            }
        });
        keepGrid(parts, state);
        sync();
    }

    // The Manufacturers tab, and its Filters page. Its ticks and choices are kept apart from the Categories tab's.
    const makerBoxes = root.querySelectorAll('[data-ew-manufacturer]');
    const makerFiltersFor = root.getAttribute('data-ew-manufacturer-filters-for');

    if (makerBoxes.length > 0 || makerFiltersFor) {
        const kept = state.manufacturers && typeof state.manufacturers === 'object' && !Array.isArray(state.manufacturers) ? state.manufacturers : {};
        const parts = choiceParts();

        state.manufacturers = kept;
        kept.ticked = Array.isArray(kept.ticked) ? kept.ticked : [];
        kept.show = ['card', ...ONE_MANUFACTURER].includes(kept.show) ? kept.show : 'card';

        // The Filters page is one manufacturer's products: its tick keeps the address of the page.
        if (makerFiltersFor) {
            const known = kept.ticked.find((entry) => String(entry.id) === makerFiltersFor);

            kept.ticked = [{ id: makerFiltersFor, name: root.getAttribute('data-ew-manufacturer-filters-name') || '', filters: known ? known.filters : '' }];
            kept.show = 'products';
        }

        const untick = (id) => {
            dropped(parts.dropped, [], [], '');
            kept.ticked = kept.ticked.filter((each) => String(each.id) !== id);
            sync();
        };

        const sync = () => {
            if (ONE_MANUFACTURER.includes(kept.show) && kept.ticked.length > 1) {
                const before = kept.ticked;

                kept.ticked = kept.ticked.slice(0, 1);
                dropped(parts.dropped, before, kept.ticked, 'ONE_MANUFACTURER_ONLY');
            }

            save();

            const ids = kept.ticked.map((entry) => String(entry.id));
            const first = kept.ticked[0];

            makerBoxes.forEach((box) => {
                box.checked = ids.includes(box.value);
            });
            parts.shows.forEach((radio) => {
                radio.checked = radio.value === kept.show;
            });
            ['logo', 'name'].forEach((name) => {
                const box = parts.option(name);

                if (box) {
                    box.checked = kept[name] !== false;
                }
            });
            showFor(parts, kept, kept.show);
            chips(parts.ticked, kept.ticked, untick);

            if (parts.filtersGo) {
                parts.filtersGo.hidden = !first || kept.show !== 'products' || !first.filters;
                parts.filtersGo.href = first && first.filters ? first.filters : '#';
            }

            if (!first) {
                showPanels([]);
            } else if (kept.show === 'link') {
                showPanels([parts.choices, linkPanelFor('manufacturer:' + first.id, first.name)]);
            } else {
                showPanels([parts.choices]);
            }

            render();
        };

        compose = () => {
            const ids = kept.ticked.map((entry) => entry.id);

            if (ids.length === 0) {
                return ['', 'TICK_MANUFACTURER'];
            }

            if (kept.show === 'link') {
                return linkOf(manufacturerAddress(ids[0]));
            }

            return [manufacturerVariable(ids, kept.show, {
                logo: kept.logo !== false,
                name: kept.name !== false,
                filters: readFilters(parts.filtersBox),
                number: kept.number,
                order: kept.order,
                link: kept.link !== false,
            }), kept.show === 'card' ? 'MANUFACTURER_PARTS_NONE' : 'TICK_MANUFACTURER'];
        };

        makerBoxes.forEach((box) => box.addEventListener('change', () => {
            const entry = { id: box.value, name: box.getAttribute('data-ew-name') || '', filters: box.getAttribute('data-ew-filters-address') || '' };
            const others = kept.ticked.filter((each) => String(each.id) !== box.value);
            const before = kept.ticked;

            if (!box.checked) {
                kept.ticked = others;
            } else if (ONE_MANUFACTURER.includes(kept.show)) {
                kept.ticked = [entry];
            } else {
                kept.ticked = others.concat([entry]);
            }

            dropped(parts.dropped, box.checked ? before : [], kept.ticked, 'ONE_MANUFACTURER_ONLY');
            sync();
        }));
        parts.shows.forEach((radio) => radio.addEventListener('change', () => {
            dropped(parts.dropped, [], [], '');
            kept.show = radio.value;
            sync();
        }));
        ['logo', 'name'].forEach((name) => {
            const box = parts.option(name);

            if (box) {
                box.addEventListener('change', () => {
                    kept[name] = box.checked;
                    save();
                });
            }
        });
        keepGrid(parts, kept);
        sync();
    }

    render();
})(window, document);

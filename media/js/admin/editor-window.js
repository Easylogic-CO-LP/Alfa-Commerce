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
 *   Products     Link: a plain link to the product's page, from the Link panel (the words, required, start as the
 *                words selected in the editor, else the name; a title; a new tab); Card: {aitem 12}, or with a
 *                variant {aitem 12 variant=17}; Parts: {aitem 12 show=image,name}, from the ticks of the Parts panel,
 *                its combination (variant=17) and "Links to the product" (link=0 when unticked).
 *   Categories   the ticked categories, in the order ticked, shown as Show says: Category card {acategory 31,32},
 *                Its subcategories {acategory 30,40 show=children}, Its products {acategory 31 show=products},
 *                Path {acategory 31 show=path}, or Link, a plain link to the category's page. Picture (image=1) and
 *                Number of products (count=1) are for the cards; How many (count=4), the sort (order=price) and the
 *                link to the page after them (link=0 when unticked) for the products. Its products, Path and Link take one category: while one of them is chosen a tick
 *                replaces the one before. "All products" ({acategory all show=products}) takes Its products, and Link
 *                where the shop has a page of all its products. On the Filters page the choices a shopper has on
 *                the category's page are written into the variable (manufacturer=3,7 price_max=50 field5=12,13) or
 *                into the link's address (filter[manufacturer][]=3, as the category's page reads its address).
 *   Manufacturers  the ticked manufacturers, in the order ticked, shown as Show says: Manufacturer card
 *                {amanufacturer 3,5}, Logo and Name unticked logo=0 and name=0; Its products
 *                {amanufacturer 3 show=products}, with How many, the sort and the link after them as a category's, and
 *                on the Filters page the choices a shopper has on the list of its products (on_sale=1 field5=12); or
 *                Link, a plain link to the manufacturer's page, which reads no filter. Its products and Link take one
 *                manufacturer: while one of them is chosen a tick replaces the one before.
 *   Fields       the button chosen on a field's row: {afield 3}, show=value, show=label, item=12 (made by the page).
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

    window.AlfaEditorWindow = Object.freeze({ escape, link, card, parts, filterWords, categoryVariable, categoryAddress, readFilters, manufacturerVariable, manufacturerAddress });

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
    const panels = root.querySelectorAll('[data-ew-panel]');
    const linkPanel = root.querySelector('[data-ew-panel="link"]');
    const partsPanel = root.querySelector('[data-ew-panel="parts"]');
    const field = (panel, name) => (panel ? panel.querySelector(name) : null);
    const words = field(linkPanel, '[data-ew-link="words"]');
    const title = field(linkPanel, '[data-ew-link="title"]');
    const blank = field(linkPanel, '[data-ew-link="blank"]');
    let output = '';
    let compose = () => ['', 'NOTHING_YET'];
    let linkFor = '';

    /** Write what Insert will put, or why nothing yet. */
    const render = () => {
        const [made, why] = compose();

        output = made;
        will.textContent = made !== '' ? made : text(why);
        will.classList.toggle('text-muted', made === '');
        insert.disabled = made === '';
    };

    const showPanel = (panel, heading) => {
        panels.forEach((each) => {
            each.hidden = each !== panel;
        });

        if (panel) {
            field(panel, '[data-ew-panel-title]').textContent = heading;
        }
    };

    /** The Link panel for a target: its words start again as the selected words, else the name, when it changes. */
    const openLink = (key, name, heading) => {
        if (key !== linkFor) {
            linkFor = key;
            words.value = String(state.selection || '') || name;
        }

        showPanel(linkPanel, heading);
    };

    const linkOf = (href) => [link(href, words.value, title.value, blank.checked), 'LINK_WORDS_MISSING'];

    const press = (button) => {
        root.querySelectorAll('[aria-pressed]').forEach((each) => each.setAttribute('aria-pressed', each === button ? 'true' : 'false'));
    };

    insert.addEventListener('click', () => {
        if (output !== '') {
            window.parent.postMessage({ messageType: 'joomla:content-select', html: output }, window.location.origin);
        }
    });

    root.addEventListener('input', render);
    root.addEventListener('change', render);

    // A button that carries its result (a field's Name and values, Values only, Name only).
    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-ew-output]');

        if (button) {
            const made = button.getAttribute('data-ew-output') || '';

            press(button);
            showPanel(null, '');
            compose = () => [made, 'NOTHING_YET'];
            render();
        }
    });

    // The Products tab.
    const combination = field(partsPanel, '[data-ew-combination]');

    root.addEventListener('click', (event) => {
        const button = event.target.closest('[data-ew-action]');
        const row = button ? button.closest('[data-ew-product]') : null;

        if (!row) {
            return;
        }

        const id = Number(row.getAttribute('data-ew-id'));
        const name = row.getAttribute('data-ew-name') || '';
        const action = button.getAttribute('data-ew-action');

        press(button);

        if (action === 'link') {
            const href = row.getAttribute('data-ew-href') || '';

            openLink('product:' + id, name, text('LINK_TO', name));
            compose = () => linkOf(href);
        } else if (action === 'parts') {
            let variants = [];

            try {
                variants = JSON.parse(row.getAttribute('data-ew-variants') || '[]');
            } catch (error) {
                variants = [];
            }

            while (combination.options.length > 1) {
                combination.remove(1);
            }

            variants.forEach((variant) => combination.add(new Option(variant.name, String(variant.id))));
            combination.value = '';
            field(partsPanel, '[data-ew-combinations]').hidden = variants.length === 0;
            showPanel(partsPanel, text('PARTS_OF', name));
            compose = () => [
                parts(
                    id,
                    Array.from(partsPanel.querySelectorAll('[data-ew-part]:checked')).map((box) => box.getAttribute('data-ew-part')),
                    combination.value,
                    field(partsPanel, '[data-ew-part-link]').checked,
                ),
                'PARTS_NONE',
            ];
        } else {
            const made = card(id, button.getAttribute('data-ew-variant'));

            showPanel(null, '');
            compose = () => [made, 'NOTHING_YET'];
        }

        render();
    });

    // The Categories tab, and its Filters page.
    const boxes = root.querySelectorAll('[data-ew-category]');
    const shows = root.querySelectorAll('[data-ew-show]');
    const filtersFor = root.getAttribute('data-ew-filters-for');

    if (boxes.length > 0 || filtersFor) {
        const allLink = root.getAttribute('data-ew-all-link') === '1';
        const option = (name) => root.querySelector('[data-ew-option="' + name + '"]');
        const number = root.querySelector('[data-ew-number]');
        const order = root.querySelector('[data-ew-order]');
        const ticked = root.querySelector('[data-ew-ticked]');
        const filtersGo = root.querySelector('[data-ew-filters-go]');
        const filtersBox = root.querySelector('[data-ew-filters]');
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

        // A show the ticks cannot take falls back to the one they can, and a show of one category keeps the first tick.
        const settle = () => {
            if (!allowed(state.show)) {
                state.show = 'products';
            }

            if (ONE_CATEGORY.includes(state.show) && state.categories.length > 1) {
                state.categories = state.categories.slice(0, 1);
            }

            save();
        };

        const sync = () => {
            settle();

            const ids = state.categories.map((entry) => String(entry.id));
            const first = state.categories[0];
            const one = first && (ONE_CATEGORY.includes(state.show) || first.id === 'all');

            boxes.forEach((box) => {
                box.checked = ids.includes(box.value);
            });
            shows.forEach((radio) => {
                radio.checked = radio.value === state.show;
                radio.disabled = !allowed(radio.value);
            });
            ['image', 'count'].forEach((name) => {
                const box = option(name);

                if (box) {
                    box.checked = Boolean(state[name]);
                    box.disabled = !CARDS.includes(state.show);
                }
            });

            if (option('link')) {
                option('link').checked = state.link !== false;
                option('link').disabled = state.show !== 'products';
            }
            root.querySelectorAll('[data-ew-for-show]').forEach((part) => {
                part.hidden = !part.getAttribute('data-ew-for-show').split(' ').includes(state.show);
            });

            if (number) {
                number.value = state.number || '';
            }

            if (order) {
                order.value = state.order || '';
            }

            if (ticked) {
                ticked.textContent = state.categories.map((entry) => entry.name).join(', ');
                ticked.closest('[data-ew-ticked-line]').hidden = state.categories.length === 0 || filtersFor !== null;
            }

            if (filtersGo) {
                filtersGo.hidden = !one || !['products', 'link'].includes(state.show) || !first.filters;
                filtersGo.href = first && first.filters ? first.filters : '#';
            }

            if (state.show === 'link' && first) {
                openLink('category:' + first.id, first.name, text('LINK_TO', first.name));
            } else {
                showPanel(null, '');
            }

            render();
        };

        compose = () => {
            const ids = state.categories.map((entry) => entry.id);

            if (ids.length === 0) {
                return ['', 'TICK_ONE'];
            }

            const filters = readFilters(filtersBox);
            const chosen = order ? order.options[order.selectedIndex] : null;

            if (state.show === 'link') {
                return linkOf(categoryAddress(ids[0], filters, filtersBox && chosen ? chosen.getAttribute('data-ew-ordering') || '' : ''));
            }

            return [categoryVariable(ids, state.show, {
                image: state.image, count: state.count, filters, number: state.number, order: state.order, link: state.link !== false,
            }), 'TICK_ONE'];
        };

        boxes.forEach((box) => box.addEventListener('change', () => {
            const entry = { id: box.value, name: box.getAttribute('data-ew-name') || '', filters: box.getAttribute('data-ew-filters-address') || '' };
            const others = state.categories.filter((each) => String(each.id) !== box.value);

            if (!box.checked) {
                state.categories = others;
            } else if (entry.id === 'all' || ONE_CATEGORY.includes(state.show)) {
                state.categories = [entry];
            } else {
                state.categories = others.filter((each) => each.id !== 'all').concat([entry]);
            }

            sync();
        }));
        shows.forEach((radio) => radio.addEventListener('change', () => {
            state.show = radio.value;
            sync();
        }));
        ['image', 'count', 'link'].forEach((name) => {
            const box = option(name);

            if (box) {
                box.addEventListener('change', () => {
                    state[name] = box.checked;
                    save();
                });
            }
        });

        if (number) {
            number.addEventListener('input', () => {
                const value = Math.floor(Number(number.value));

                state.number = Number.isFinite(value) && value > 0 ? Math.min(value, Number(number.max) || value) : '';
                save();
            });
        }

        if (order) {
            order.addEventListener('change', () => {
                state.order = order.value;
                save();
            });
        }

        root.querySelectorAll('[data-ew-untick]').forEach((button) => button.addEventListener('click', () => {
            state.categories = [];
            sync();
        }));

        sync();
    }

    // The Manufacturers tab, and its Filters page. Its ticks and choices are kept apart from the Categories tab's.
    const makerBoxes = root.querySelectorAll('[data-ew-manufacturer]');
    const makerFiltersFor = root.getAttribute('data-ew-manufacturer-filters-for');

    if (makerBoxes.length > 0 || makerFiltersFor) {
        const kept = state.manufacturers && typeof state.manufacturers === 'object' && !Array.isArray(state.manufacturers) ? state.manufacturers : {};
        const option = (name) => root.querySelector('[data-ew-option="' + name + '"]');
        const number = root.querySelector('[data-ew-number]');
        const order = root.querySelector('[data-ew-order]');
        const ticked = root.querySelector('[data-ew-ticked]');
        const filtersGo = root.querySelector('[data-ew-filters-go]');
        const filtersBox = root.querySelector('[data-ew-filters]');
        const makerShows = root.querySelectorAll('[data-ew-show]');

        state.manufacturers = kept;
        kept.ticked = Array.isArray(kept.ticked) ? kept.ticked : [];
        kept.show = ['card', ...ONE_MANUFACTURER].includes(kept.show) ? kept.show : 'card';

        // The Filters page is one manufacturer's products: its tick keeps the address of the page.
        if (makerFiltersFor) {
            const known = kept.ticked.find((entry) => String(entry.id) === makerFiltersFor);

            kept.ticked = [{ id: makerFiltersFor, name: root.getAttribute('data-ew-manufacturer-filters-name') || '', filters: known ? known.filters : '' }];
            kept.show = 'products';
        }

        const sync = () => {
            if (ONE_MANUFACTURER.includes(kept.show) && kept.ticked.length > 1) {
                kept.ticked = kept.ticked.slice(0, 1);
            }

            save();

            const ids = kept.ticked.map((entry) => String(entry.id));
            const first = kept.ticked[0];

            makerBoxes.forEach((box) => {
                box.checked = ids.includes(box.value);
            });
            makerShows.forEach((radio) => {
                radio.checked = radio.value === kept.show;
            });
            ['logo', 'name'].forEach((name) => {
                const box = option(name);

                if (box) {
                    box.checked = kept[name] !== false;
                    box.disabled = kept.show !== 'card';
                }
            });

            if (option('link')) {
                option('link').checked = kept.link !== false;
                option('link').disabled = kept.show !== 'products';
            }
            root.querySelectorAll('[data-ew-for-show]').forEach((part) => {
                part.hidden = !part.getAttribute('data-ew-for-show').split(' ').includes(kept.show);
            });

            if (number) {
                number.value = kept.number || '';
            }

            if (order) {
                order.value = kept.order || '';
            }

            if (ticked) {
                ticked.textContent = kept.ticked.map((entry) => entry.name).join(', ');
                ticked.closest('[data-ew-ticked-line]').hidden = kept.ticked.length === 0;
            }

            if (filtersGo) {
                filtersGo.hidden = !first || kept.show !== 'products' || !first.filters;
                filtersGo.href = first && first.filters ? first.filters : '#';
            }

            if (kept.show === 'link' && first) {
                openLink('manufacturer:' + first.id, first.name, text('LINK_TO', first.name));
            } else {
                showPanel(null, '');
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
                filters: readFilters(filtersBox),
                number: kept.number,
                order: kept.order,
                link: kept.link !== false,
            }), kept.show === 'card' ? 'MANUFACTURER_PARTS_NONE' : 'TICK_MANUFACTURER'];
        };

        makerBoxes.forEach((box) => box.addEventListener('change', () => {
            const entry = { id: box.value, name: box.getAttribute('data-ew-name') || '', filters: box.getAttribute('data-ew-filters-address') || '' };
            const others = kept.ticked.filter((each) => String(each.id) !== box.value);

            if (!box.checked) {
                kept.ticked = others;
            } else if (ONE_MANUFACTURER.includes(kept.show)) {
                kept.ticked = [entry];
            } else {
                kept.ticked = others.concat([entry]);
            }

            sync();
        }));
        makerShows.forEach((radio) => radio.addEventListener('change', () => {
            kept.show = radio.value;
            sync();
        }));
        ['logo', 'name', 'link'].forEach((name) => {
            const box = option(name);

            if (box) {
                box.addEventListener('change', () => {
                    kept[name] = box.checked;
                    save();
                });
            }
        });

        if (number) {
            number.addEventListener('input', () => {
                const value = Math.floor(Number(number.value));

                kept.number = Number.isFinite(value) && value > 0 ? Math.min(value, Number(number.max) || value) : '';
                save();
            });
        }

        if (order) {
            order.addEventListener('change', () => {
                kept.order = order.value;
                save();
            });
        }

        root.querySelectorAll('[data-ew-untick]').forEach((button) => button.addEventListener('click', () => {
            kept.ticked = [];
            sync();
        }));

        sync();
    }

    render();
})(window, document);

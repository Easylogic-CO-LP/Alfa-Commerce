/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * Compact price-matrix editor: delegated row add/remove and the
 * price/adjust mode switch. Behavior binds to data-price-* attributes
 * (classes are styling-only); every handler requires an .prices
 * ancestor so the document-level delegation never reacts to foreign
 * markup. One listener serves every editor on the page (item prices +
 * each combination's editor).
 */
(() => {
    'use strict';

    if (window.alfaPricesInit) {
        return;
    }

    window.alfaPricesInit = true;

    // Two-way net <-> final (tax-inclusive) sync: taxes ONLY, so the stored
    // prices never depend on today's discounts. The full engine result
    // (final = a*net + b, discounts included, coefficients from two real
    // engine runs server-side) feeds the read-only "after discounts" figure.
    const calc = (row) => ({
        a: parseFloat(row.dataset.calcA || '1') || 1,
        b: parseFloat(row.dataset.calcB || '0') || 0,
        tax: parseFloat(row.dataset.taxFactor || '1') || 1,
        dec: parseInt(row.dataset.decimals || '2', 10),
        // The item base net an adjust row applies its delta to, resolved by the
        // storefront engine under this row's own context and quantity tier, the
        // same row set as its tax factor.
        base: parseFloat(row.dataset.baseNet || '0') || 0,
        // Whether that base is a sale: then the engine runs no regular discount.
        baseSale: row.dataset.baseSale === '1',
        // The separators the row's currency writes its amounts with (AlfapricesField::figureFormat()).
        dsep: row.dataset.decimalSeparator ?? '.',
        tsep: row.dataset.thousandSeparator ?? '',
    });

    // A figure shown as text, as the shop writes the row currency's amounts: "11,16" or "1.234,50" where the currency
    // writes a comma, the same as the row's figures drawn on the server. An input's value keeps toFixed()'s dot.
    const figureOf = (amount, places, c) => {
        const fixed = Math.abs(amount).toFixed(places);
        const [whole, part] = fixed.split('.');
        const grouped = c.tsep === '' ? whole : whole.replace(/\B(?=(\d{3})+(?!\d))/g, c.tsep);
        const sign = amount < 0 && Number(fixed) !== 0 ? '-' : '';

        return sign + grouped + (part === undefined ? '' : c.dsep + part);
    };

    // input step for N decimal places: 2 -> 0.01, 0 -> 1, 8 -> 0.00000001
    const stepOf = (places) => (places > 0 ? '0.' + '0'.repeat(places - 1) + '1' : '1');

    const pairs = [
        ['[data-price-value]', '[data-price-final]', (v, c) => v * c.tax, (c) => c.dec],
        // A typed with-tax price back-computes the canonical base to eight places.
        ['[data-price-final]', '[data-price-value]', (v, c) => v / c.tax, () => 8],
    ];

    const applyOp = (base, op, amount) => {
        switch (op) {
            case '-': return base - amount;
            case '%': return base * (1 + amount / 100);
            case '-%': return base * (1 - amount / 100);
            default: return base + amount;
        }
    };

    const rowMode = (row) => row.dataset.mode || 'price';

    // The variant NET implied by a row: a set price IS the net; an adjust applies
    // its op on the item base net (start) or on the grossed base, back to net (final).
    const effectiveNet = (row, c) => {
        const v = parseFloat(row.querySelector('[data-price-value]')?.value);

        if (isNaN(v)) {
            return NaN;
        }

        if (rowMode(row) === 'price') {
            return v;
        }

        const op = row.querySelector('[name$="[operation]"]')?.value || '+';
        const target = row.querySelector('[name$="[adjust_target]"]:checked, [data-price-target]')?.value || 'final';
        const base = c.base;

        return target === 'start' ? applyOp(base, op, v) : applyOp(base * c.tax, op, v) / c.tax;
    };

    // The row's "after discounts" figure is the engine's result for it: a row
    // carrying its own sale, or an adjust on a sale base, takes no regular
    // discount; any other row is a*net + b, and never below zero: a fixed amount
    // is capped at what the line holds, so a unit below it is charged nothing.
    const afterDiscounts = (row, c, net) => {
        const sale = row.dataset.override || '';
        const amount = parseFloat(row.querySelector('[data-price-override]')?.value);

        // A sale counts once its input holds an amount, and never below zero: the
        // engine prices a row with no amount as a*net + b and floors a sale at zero.
        if (rowMode(row) === 'price' && sale !== '' && !Number.isNaN(amount)) {
            const floored = Math.max(0, amount);

            return sale === 'final' ? floored : floored * c.tax;
        }

        if (rowMode(row) === 'adjust' && c.baseSale) {
            return net * c.tax;
        }

        return Math.max(0, (net * c.a) + c.b);
    };

    // A rule as the sentence names it: its name, and the rate the engine applied when it has one (the chips' own rule).
    const ruleLabel = (discount) => (Number(discount.percent) > 0
        ? discount.name + ' \u2212' + Number(discount.percent) + '%'
        : discount.name);

    // The sentence under the after-discounts figure: the rules applied now, or, once the row carries a sale, the
    // rules the sale replaces and what they would give (a*net + b, never below zero). The names come with the
    // preview and are kept on the note; the server renders the first sentence the same way.
    const updateRulesNote = (row, net) => {
        const note = row.querySelector('[data-price-rules-note]');
        const text = note?.querySelector('[data-price-rules-text]');

        if (!note || !text) {
            return;
        }

        // The product's own switch: excluded from every discount rule, whatever the rules say.
        const excluded = note.dataset.rulesExcluded === '1';
        text.classList.toggle('text-warning', excluded);

        if (excluded) {
            text.textContent = Joomla.Text._('COM_ALFA_PRICES_RULES_EXCLUDED');
            note.hidden = false;

            return;
        }

        const names = note.dataset.ruleNames || '';

        if (names === '') {
            note.hidden = true;
            text.textContent = '';

            return;
        }

        const type = row.querySelector('[data-price-override-type]:checked')?.value || '';
        const sale = parseFloat(row.querySelector('[data-price-override]')?.value);
        const c = calc(row);
        const rowNet = net ?? parseFloat(row.querySelector('[data-price-value]')?.value);
        const replaced = rowMode(row) === 'price' && (type === 'start' || type === 'final') && !Number.isNaN(sale) && !Number.isNaN(rowNet);

        text.textContent = replaced
            ? Joomla.Text._('COM_ALFA_PRICES_SALE_REPLACES_RULES')
                .replace('%1$s', names)
                .replace('%2$s', figureOf(Math.max(0, (rowNet * c.a) + c.b), c.dec, c))
            : Joomla.Text._('COM_ALFA_PRICES_RULES_APPLIED').replace('%s', names);
        note.hidden = false;
    };

    const refreshCurrent = (row, net) => {
        const current = row.querySelector('[data-price-current]');

        if (!current) {
            return;
        }

        const c = calc(row);
        const rowNet = net ?? (rowMode(row) === 'adjust' ? effectiveNet(row, c) : parseFloat(row.querySelector('[data-price-value]')?.value));
        const figure = Number.isNaN(rowNet) ? NaN : afterDiscounts(row, c, rowNet);

        current.textContent = Number.isNaN(figure) ? '-' : figureOf(figure, c.dec, c);
        updateRulesNote(row, rowNet);
    };

    const inverseOp = (base, op, result) => {
        switch (op) {
            case '-': return base - result;
            case '%': return base ? (result / base - 1) * 100 : 0;
            case '-%': return base ? (1 - result / base) * 100 : 0;
            default: return result - base;
        }
    };

    // Adjust mode, amount -> final (gross, BEFORE discounts) + after-discounts.
    // The final stays editable (two-way, like the grid quick edit).
    const refreshAdjustFigures = (row) => {
        if (rowMode(row) !== 'adjust') {
            return;
        }

        const c = calc(row);
        const net = effectiveNet(row, c);
        const finalEl = row.querySelector('[data-price-final]');

        if (finalEl) {
            finalEl.value = isNaN(net) ? '' : (net * c.tax).toFixed(c.dec);
        }

        refreshCurrent(row, net);
    };

    // Adjust mode, final -> amount (the posted source). Reverse of effectiveNet.
    const refreshAdjustAmount = (row) => {
        if (rowMode(row) !== 'adjust') {
            return;
        }

        const c = calc(row);
        const finalEl = row.querySelector('[data-price-final]');
        const valueEl = row.querySelector('[data-price-value]');
        const finalPre = parseFloat(finalEl?.value);

        if (Number.isNaN(finalPre)) {
            return;
        }

        const op = row.querySelector('[name$="[operation]"]')?.value || '+';
        const target = row.querySelector('[name$="[adjust_target]"]:checked, [data-price-target]')?.value || 'final';
        const base = c.base;
        const variantNet = finalPre / c.tax;
        const amount = target === 'start'
            ? inverseOp(base, op, variantNet)
            : inverseOp(base * c.tax, op, finalPre);

        if (valueEl) {
            valueEl.value = amount.toFixed(8);
        }

        refreshCurrent(row, variantNet);
    };

    // Apply a mode switch's consequences: adjust derives a read-only final; price
    // restores the editable net<->gross pair from the current net value.
    const syncModeState = (row) => {
        const finalEl = row.querySelector('[data-price-final]');

        if (rowMode(row) === 'adjust') {
            refreshAdjustFigures(row);
        } else {
            if (finalEl) {
                finalEl.readOnly = false;
            }

            row.querySelector('[data-price-value]')?.dispatchEvent(new Event('input', { bubbles: true }));
        }
    };

    // The price a sale replaces: the net when the sale pins the net, the price
    // with taxes when it pins the final (none while the row's tax is not known
    // yet: the with-tax box is shut). NaN when there is no such price.
    const saleBase = (row) => {
        const type = row.querySelector('[data-price-override-type]:checked')?.value || '';
        const net = parseFloat(row.querySelector('[data-price-value]')?.value);

        if ((type !== 'start' && type !== 'final') || Number.isNaN(net) || net <= 0) {
            return NaN;
        }

        if (type === 'final') {
            const final = row.querySelector('[data-price-final]');

            return final && final.disabled ? NaN : net * calc(row).tax;
        }

        return net;
    };

    // Which input of the sale the merchant types in, amount or percent; the other follows it. Kept on the row,
    // never posted: the amount is what is stored, the percent is a helper for typing.
    const saleBy = (row) => (row.dataset.saleBy === 'percent' ? 'percent' : 'amount');

    // The percent follows the amount: the share the sale takes off the price it replaces fills the percent input, and
    // the figure after the input typed in shows the other one (the percent while the amount is typed, the amount while
    // the percent is typed). The percent input's name and the figure's tip name the price; the figure warns when the
    // sale takes more than half the price, or when the sale is above the price (a net sale above the net is what the
    // save refuses). No price to take it off: no share, no figure, and a plain name. With writeValue false the
    // percent the merchant is typing right now stays as typed.
    const updateSalePercent = (row, writeValue = true) => {
        const percent = row.querySelector('[data-price-sale-percent]');
        const figure = row.querySelector('[data-price-sale-figure]');
        const amount = row.querySelector('[data-price-override]');

        if (!percent || !figure || !amount) {
            return;
        }

        const base = saleBase(row);
        const sale = parseFloat(amount.value);
        const share = Number.isNaN(base) || Number.isNaN(sale) ? NaN : ((base - sale) / base) * 100;
        const named = Number.isNaN(base)
            ? Joomla.Text._('COM_ALFA_PRICES_SALE_BY_PERCENT')
            : Joomla.Text._('COM_ALFA_PRICES_SALE_PERCENT_OF').replace('%s', figureOf(base, calc(row).dec, calc(row)));

        if (writeValue) {
            percent.value = Number.isNaN(share) ? '' : String(Number(share.toFixed(2)));
        }

        percent.setAttribute('aria-label', named);
        figure.title = named;
        figure.toggleAttribute('data-warns', share > 50 || share < 0);

        // More than 100% off is a sale below zero: said under the sale, and refused by the save.
        const limit = row.querySelector('[data-price-sale-limit]');

        if (limit) {
            limit.hidden = !(share > 100);
        }

        if (Number.isNaN(share)) {
            figure.textContent = '';
        } else {
            const c = calc(row);

            figure.textContent = saleBy(row) === 'percent'
                ? '= ' + amount.value.replace('.', c.dsep)
                : '= ' + String(Number(share.toFixed(2))).replace('.', c.dsep) + '%';
        }
    };

    // Draw the row's choice: the cycle button names it, the hint that the amount is what is stored shows while the
    // percent is typed, and the figure after the input shows the other one. prices.css shows only the input typed
    // in; the other is read-only as well, so the browser never checks a figure it does not show.
    const applySaleBy = (row) => {
        const by = saleBy(row);
        const amount = row.querySelector('[data-price-override]');
        const percent = row.querySelector('[data-price-sale-percent]');
        const button = row.querySelector('[data-price-sale-by-cycle]');
        const hint = row.querySelector('[data-price-sale-by-hint]');

        if (amount) {
            amount.readOnly = by === 'percent';
        }

        if (percent) {
            percent.readOnly = by === 'amount';
        }

        if (button) {
            const label = button.dataset[by === 'percent' ? 'labelPercent' : 'labelAmount'] || by;

            button.textContent = label;
            button.title = label;
        }

        if (hint) {
            hint.hidden = by !== 'percent';
        }

        // The percent is worked out again from the amount: the input now typed in starts from the sale as it stands.
        updateSalePercent(row);
    };

    // The amount follows a typed percent: the price the sale replaces less that share, rounded to the row's
    // decimals. A cleared percent clears the amount; without a price to take the share off, nothing is computed.
    const updateSaleAmount = (row) => {
        const amount = row.querySelector('[data-price-override]');
        const percent = row.querySelector('[data-price-sale-percent]');

        if (!amount || !percent) {
            return;
        }

        if (percent.value === '') {
            amount.value = '';

            return;
        }

        const base = saleBase(row);
        const share = parseFloat(percent.value);

        if (Number.isNaN(base) || Number.isNaN(share)) {
            return;
        }

        amount.value = (base * (1 - share / 100)).toFixed(calc(row).dec);
    };

    // Custom discount hint: the computed other end of the pinned price.
    // Starting shows the resulting final (taxes on top), Final shows the net.
    const updateOverrideHint = (row) => {
        const hint = row.querySelector('[data-price-override-hint]');

        if (!hint) {
            return;
        }

        const type = row.querySelector('[data-price-override-type]:checked')?.value || '';
        const amount = parseFloat(row.querySelector('[data-price-override]')?.value);

        if (type === '' || Number.isNaN(amount)) {
            hint.hidden = true;

            return;
        }

        const c = calc(row);
        hint.hidden = false;
        hint.textContent = type === 'start'
            ? Joomla.Text._('COM_ALFA_PRICES_FINAL') + ': ' + figureOf(amount * c.tax, c.dec, c)
            : Joomla.Text._('COM_ALFA_PRICES_PRICE') + ': ' + figureOf(amount / (c.tax || 1), c.dec + 2, c);
    };

    document.addEventListener('input', (event) => {
        const field = event.target;
        const row = field.closest('.price-row');

        if (!row || !row.closest('.prices')) {
            return;
        }

        // The sale amount typed: the percent follows it.
        if (field.matches('[data-price-override]')) {
            updateSalePercent(row);
            updateOverrideHint(row);
            refreshCurrent(row);

            return;
        }

        // The sale percent typed: the amount follows it, and everything that reads the amount; the typed percent
        // stays as typed (the rounded amount would give it back with more digits), only its label is refreshed.
        if (field.matches('[data-price-sale-percent]')) {
            updateSaleAmount(row);
            updateSalePercent(row, false);
            updateOverrideHint(row);
            refreshCurrent(row);

            return;
        }

        // Adjust mode (two-way): typing the amount drives the final; typing the
        // final back-computes the amount, like the grid quick edit.
        if (rowMode(row) === 'adjust') {
            if (field.matches('[data-price-final]')) {
                refreshAdjustAmount(row);
            } else if (field.matches('[data-price-value]')) {
                refreshAdjustFigures(row);
            }

            return;
        }

        for (const [from, to, convert, decimals] of pairs) {
            if (field.matches(from)) {
                const twin = row.querySelector(to);

                // A shut with-tax box (a new item: no tax yet) shows no figure.
                if (twin && !twin.disabled) {
                    const c = calc(row);
                    twin.value = field.value === '' ? '' : convert(parseFloat(field.value), c).toFixed(decimals(c));
                }

                updateSalePercent(row);
                refreshCurrent(row);

                return;
            }
        }
    });

    // LIVE context refresh: when a row's pricing dimension changes, fetch
    // fresh engine coefficients + applied taxes/discounts for the new context
    // from item.pricePreview; the preview never goes stale.
    const DIMENSIONS = ['currency_id', 'country_id', 'usergroup_id', 'user_id', 'quantity_start', 'quantity_end'];

    const applyPreview = (row, preview) => {
        row.dataset.calcA = preview.a;
        row.dataset.calcB = preview.b;
        row.dataset.taxFactor = preview.taxFactor;
        row.dataset.decimals = preview.decimals ?? 2;

        if (preview.decimalSeparator !== undefined) {
            row.dataset.decimalSeparator = preview.decimalSeparator;
            row.dataset.thousandSeparator = preview.thousandSeparator ?? '';
        }
        row.dataset.baseNet = preview.baseNet;
        row.dataset.baseSale = preview.baseSale ? '1' : '0';

        const c = calc(row);
        const net = row.querySelector('[data-price-value]');
        const final = row.querySelector('[data-price-final]');
        const netValue = parseFloat(net?.value);

        if (net) {
            net.step = stepOf(8);
        }

        if (final) {
            final.step = stepOf(c.dec);

            // Price mode: net x tax. Adjust mode: derived from the base (handled below).
            if (rowMode(row) !== 'adjust') {
                final.value = Number.isNaN(netValue) ? '' : (netValue * c.tax).toFixed(c.dec);
            }
        }

        if (rowMode(row) === 'adjust') {
            refreshAdjustFigures(row);
        }

        updateSalePercent(row);
        updateOverrideHint(row);

        const taxes = preview.taxes || [];
        const discounts = preview.discounts || [];

        const discountChip = (discount) => {
            const chip = document.createElement('span');
            chip.className = 'applied-discount';
            // The rate the engine actually applied, or no rate at all: the same
            // predicate the storefront breakdown uses, so the two cannot disagree about
            // one rule. A sale/override row is a fixed amount carrying a real,
            // money-derived rate, and it keeps it.
            chip.textContent = Number(discount.percent) > 0
                ? discount.name + ' \u2212' + Number(discount.percent) + '%'
                : discount.name;

            return chip;
        };

        const taxChip = (tax) => {
            const chip = document.createElement('span');
            chip.className = 'applied-tax';
            chip.textContent = tax.name + ' +' + Number(tax.rate) + '%';

            return chip;
        };

        // ONE pipeline line under Final price, in APPLICATION order like the
        // frontend breakdown: before-tax discounts -> taxes -> after-tax discounts.
        row.querySelector('[data-price-pipeline]')?.replaceChildren(
            ...discounts.filter((d) => (d.timing || 'before_tax') === 'before_tax').map(discountChip),
            ...taxes.map(taxChip),
            ...discounts.filter((d) => (d.timing || 'before_tax') === 'after_tax').map(discountChip),
        );

        // The rules the sentence under the figure names, as the preview lists them now, and whether the product's own
        // switch excludes it from them all.
        const note = row.querySelector('[data-price-rules-note]');

        if (note) {
            note.dataset.ruleNames = discounts.map(ruleLabel).join(', ');
            note.dataset.rulesExcluded = preview.excluded ? '1' : '';
        }

        // Today's selling price (only meaningful while discounts run).
        const discountCell = row.querySelector('[data-price-discounts]');

        if (discountCell) {
            discountCell.hidden = !discounts.length;
            refreshCurrent(row);
        }
    };

    // The item form's pricing context: its default category, categories and
    // manufacturers. A product not saved yet has none stored, so its preview is
    // asked without an id and with the ones its form holds now. A saved product
    // whose form holds other ones than it has stored (data-item-categories and
    // data-item-manufacturers, rendered from its links) is asked with its id and
    // them. Either way the engine prices it as it will be once saved with them; a
    // saved product whose form holds its stored ones is asked as before. Field
    // name -> the request key item.pricePreview reads.
    const CONTEXT_FIELDS = {
        'jform[id_category_default]': 'id_category_default',
        'jform[categories][]': 'categories[]',
        'jform[manufacturers][]': 'manufacturers[]',
    };

    // The product's own discount rules switch (a radio: the checked value, 1 when the form has none).
    const SWITCH_FIELD = 'jform[discount_rules]';
    const switchValue = (form) => form.querySelector('[name="' + SWITCH_FIELD + '"]:checked')?.value ?? '1';

    const itemIdOf = (root) => parseInt(root.dataset.itemId || '0', 10);

    // The values one context field of the item form holds ([] without the field).
    const contextValues = (form, name) => [...form.querySelectorAll('[name="' + name + '"]')]
        .flatMap((field) => (field.tagName === 'SELECT' ? [...field.selectedOptions].map((option) => option.value) : [field.value]));

    // Ids as the save stores them, to compare with the stored ones: each positive id once, ascending.
    const idList = (values) => [...new Set(values.map((value) => parseInt(value, 10)).filter((id) => id > 0))]
        .sort((a, b) => a - b)
        .join(',');

    // Whether an editor's requests carry its item form's context: always for a
    // product not saved yet; for a saved one while its form differs from what it
    // has stored (the default category joins the categories, as the save does).
    const sendsContext = (root) => {
        if (!itemIdOf(root)) {
            return true;
        }

        const form = root.closest('form');

        if (!form || root.dataset.itemCategories === undefined || !form.querySelector('[name="jform[id_category_default]"]')) {
            return false;
        }

        const categories = idList([...contextValues(form, 'jform[categories][]'), ...contextValues(form, 'jform[id_category_default]')]);

        return categories !== root.dataset.itemCategories
            || idList(contextValues(form, 'jform[manufacturers][]')) !== (root.dataset.itemManufacturers || '')
            || switchValue(form) !== (root.dataset.itemDiscountRules || '1');
    };

    // A variant's editor (its Studio) names the variant; the variant's own discount rules switch sits beside it, found
    // by the variant's id. The choice it holds now: '' as the product, '1' the rules apply, '0' excluded; null without it.
    const variantChoice = (root) => {
        const id = root.dataset.combinationId;
        const form = root.closest('form');

        if (!id || !form) {
            return null;
        }

        return form.querySelector('[data-price-variant-rules="' + id + '"] input:checked')?.value ?? null;
    };

    // Whether a variant's switch holds another choice than the one its rows were previewed under.
    const variantMoved = (root) => {
        const choice = variantChoice(root);

        return choice !== null && choice !== (root.dataset.variantRules ?? '');
    };

    // The item form's pricing context, as the save will read it.
    const appendItemContext = (params, root) => {
        const form = root.closest('form');

        if (!form) {
            return;
        }

        for (const [name, key] of Object.entries(CONTEXT_FIELDS)) {
            contextValues(form, name).forEach((value) => params.append(key, value));
        }

        if (form.querySelector('[name="' + SWITCH_FIELD + '"]')) {
            params.set('discount_rules', switchValue(form));
        }
    };

    // The with-tax box opens once a preview has come: its tax factor is then the
    // one the product's categories give it (a new product's box is rendered shut).
    const openFinal = (row) => {
        const final = row.querySelector('[data-price-final]');

        if (final) {
            final.disabled = false;
            final.removeAttribute('title');
        }
    };

    // A refused preview of the form's context (no category): the row drops the
    // figures of a context it no longer has, and the box shuts with the reason.
    const shutFinal = (row, message) => {
        const final = row.querySelector('[data-price-final]');

        applyPreview(row, { a: 1, b: 0, taxFactor: 1, decimals: row.dataset.decimals, baseNet: 0, baseSale: false, taxes: [], discounts: [], excluded: false });

        if (final) {
            final.disabled = true;
            final.value = '';

            if (message) {
                final.title = message;
            }
        }

        // A pinned final price has no price to take its percent off while the tax is not known.
        updateSalePercent(row);
    };

    const refreshPreview = async (row, root) => {
        const itemId = itemIdOf(root);
        const withContext = sendsContext(root);
        const params = new URLSearchParams();
        params.set(Joomla.getOptions('csrf.token', ''), '1');

        if (itemId) {
            params.set('id', itemId);
        }

        if (withContext) {
            appendItemContext(params, root);
        }

        // A variant's row is previewed under the discount rules that variant takes: its switch as its Studio holds it.
        if (root.dataset.combinationId) {
            const choice = variantChoice(root);

            params.set('combination_id', root.dataset.combinationId);

            if (choice !== null) {
                params.set('variant_rules', choice);
            }
        }

        for (const dimension of DIMENSIONS) {
            const field = row.querySelector('[name$="[' + dimension + ']"]');

            if (field) {
                params.set(dimension, field.value);
            }
        }

        // Stale-response guard: only the latest request may apply.
        const sequence = (row.previewSequence = (row.previewSequence || 0) + 1);

        try {
            const response = await fetch('index.php?option=com_alfa&task=item.pricePreview&format=json', {
                method: 'POST',
                body: params,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await Alfa.refusal.read(response);

            if (sequence !== row.previewSequence) {
                return;
            }

            // Refused (the page outlived the session, a right taken away): the row says why under its figures, which
            // stay as they were; the next answered preview takes the sentence away.
            if (!response.ok) {
                Alfa.refusal.show(row, json.message);

                return;
            }

            Alfa.refusal.clear(row);

            if (json && json.data && !json.error) {
                openFinal(row);
                applyPreview(row, json.data);
            } else if (withContext) {
                shutFinal(row, json && json.message);
            }
        } catch (error) {
            // Network hiccup: keep the previous coefficients.
        }
    };

    // Every row of the price editors in the scope that follow their item form's
    // context, with its editor: a product not saved yet's, and a saved product's
    // item editor (it carries the stored memberships it compares the form with).
    const contextRows = (scope) => [...scope.querySelectorAll('.prices')]
        .filter((root) => !itemIdOf(root) || root.dataset.itemCategories !== undefined)
        .flatMap((root) => [...root.querySelectorAll('[data-price-rows] > .price-row')].map((row) => [row, root]));

    // Every row of the variants' price editors in the scope, with its editor: of the one variant named, or of every one.
    const variantRows = (scope, combinationId = null) => [...scope.querySelectorAll('.prices[data-combination-id]')]
        .filter((root) => combinationId === null || root.dataset.combinationId === combinationId)
        .flatMap((root) => [...root.querySelectorAll('[data-price-rows] > .price-row')].map((row) => [row, root]));

    document.addEventListener('change', (event) => {
        const mode = event.target.closest('[data-price-mode]');

        if (mode && mode.closest('.prices')) {
            const row = mode.closest('.price-row');
            row.dataset.mode = mode.value;
            syncModeState(row);

            return;
        }

        // Adjust net/gross target changed: refresh the derived final + after.
        const adjustTarget = event.target.closest('[name$="[adjust_target]"]');

        if (adjustTarget && adjustTarget.closest('.prices')) {
            refreshAdjustFigures(adjustTarget.closest('.price-row'));

            return;
        }

        // Override three-state: Off disables (and clears) the value input; an
        // active override mutes the bypassed Price/Final pair via data-override.
        const overrideType = event.target.closest('[data-price-override-type]');

        if (overrideType && overrideType.closest('.prices')) {
            const valueInput = overrideType.closest('.price-cell').querySelector('[data-price-override]');
            valueInput.disabled = overrideType.value === '';

            // The sale is posted as typed, to eight places: the save judges it.
            valueInput.step = stepOf(8);

            if (overrideType.value === '') {
                valueInput.value = '';
            }

            const overrideRow = overrideType.closest('.price-row');
            const saleBlock = overrideRow.querySelector('[data-price-sale]');

            // The sale's inputs show only while the discount is on.
            if (saleBlock) {
                saleBlock.hidden = overrideType.value === '';
            }

            overrideRow.dataset.override = overrideType.value;
            // The price the sale replaces changed (none, the net, the price with taxes): the percent follows.
            updateSalePercent(overrideRow);
            updateOverrideHint(overrideRow);
            refreshCurrent(overrideRow);

            return;
        }

        const row = event.target.closest('.price-row');
        const root = event.target.closest('.prices');
        const name = event.target.getAttribute('name') || '';

        // The item form's own pricing context changed (the fancy selects announce it
        // with a change event): every row that follows it asks again, a saved
        // product's as before once its form holds its stored memberships again.
        if (Object.hasOwn(CONTEXT_FIELDS, name) || name === SWITCH_FIELD) {
            contextRows(event.target.closest('form') || document).forEach(([contextRow, contextRoot]) => refreshPreview(contextRow, contextRoot));

            return;
        }

        // A variant's own discount rules switch changed (its Studio): every row of that variant's editor asks again.
        const variantRules = event.target.closest('[data-price-variant-rules]');

        if (variantRules) {
            variantRows(event.target.closest('form') || document, variantRules.dataset.priceVariantRules)
                .forEach(([variantRow, variantRoot]) => refreshPreview(variantRow, variantRoot));

            return;
        }

        if (row && root && DIMENSIONS.some((dimension) => name.endsWith('[' + dimension + ']'))) {
            refreshPreview(row, root);
        }
    });

    const insertRow = (wrap) => {
        const rows = wrap.querySelector('[data-price-rows]');
        const tpl = wrap.querySelector('[data-price-template]');
        const idx = 'n' + Date.now().toString(36) + rows.children.length;

        rows.insertAdjacentHTML('beforeend', tpl.innerHTML.replaceAll('__PIDX__', idx));

        // Core Joomla's re-init contract: dynamically added fields (calendar,
        // ...) initialize themselves when this event reaches them.
        const row = rows.lastElementChild;
        row.dispatchEvent(new CustomEvent('joomla:updated', { bubbles: true }));

        return row;
    };

    // Duplicate a rule: every field value crosses over EXCEPT the id (the copy
    // is a new row). The fast path for period promos: copy the base price,
    // switch the copy's custom discount on, set its Active window.
    const copyRow = (source, wrap) => {
        const target = insertRow(wrap);
        const suffix = (el) => ((el.getAttribute('name') || '').match(/\[([a-z_]+)\]$/) || [])[1];
        const targets = [...target.querySelectorAll('input[name], select[name]')];

        for (const field of source.querySelectorAll('input[name], select[name]')) {
            const key = suffix(field);

            if (!key || key === 'id') {
                continue;
            }

            if (field.type === 'radio') {
                if (field.checked) {
                    const twin = targets.find((t) => t.type === 'radio' && suffix(t) === key && t.value === field.value);

                    if (twin) {
                        twin.checked = true;
                    }
                }

                continue;
            }

            if (field.type === 'checkbox') {
                const twin = targets.find((t) => t.type === 'checkbox' && suffix(t) === key);

                if (twin) {
                    twin.checked = field.checked;
                }

                continue;
            }

            if (field.type === 'hidden') {
                // The row id was already excluded above; copy the remaining STATE-bearing
                // hidden inputs (mode / operation / adjust_target) so a duplicated adjust
                // rule stays an adjust rule instead of silently reverting to a set-price rule.
                const twin = targets.find((t) => t.type === 'hidden' && suffix(t) === key);

                if (twin) {
                    twin.value = field.value;
                }

                continue;
            }

            const twin = targets.find((t) => t.type === field.type && t.tagName === field.tagName && suffix(t) === key);
            // A searchable select (the User, Joomla's fancy select) offers only the account its row holds and those
            // found: the source's account is given to the copy with its name before it is chosen.
            const fancy = twin ? twin.closest('joomla-field-fancy-select') : null;
            const chosen = field.tagName === 'SELECT' && field.selectedOptions ? field.selectedOptions[0] : null;

            if (fancy && fancy.choicesInstance && chosen && chosen.value !== twin.value) {
                fancy.choicesInstance.setChoices([{ value: chosen.value, label: chosen.textContent, selected: true }], 'value', 'label', false);
            } else if (twin) {
                twin.value = field.value;
            }
        }

        // The copy types its sale the way the source does (the percent itself is derived again from the copied amount).
        target.dataset.saleBy = saleBy(source);
        applySaleBy(target);

        // Re-derive the presentation state from the copied values: mode attr,
        // override enable/step/hint, final twin + today figure, and fresh
        // engine coefficients for the copied dimensions.
        target.querySelector('[data-price-mode]')?.dispatchEvent(new Event('change', { bubbles: true }));
        target.querySelector('[data-price-override-type]:checked')?.dispatchEvent(new Event('change', { bubbles: true }));
        target.querySelector('[data-price-override]')?.dispatchEvent(new Event('input', { bubbles: true }));
        target.querySelector('[data-price-value]')?.dispatchEvent(new Event('input', { bubbles: true }));
        target.querySelector('[name$="[currency_id]"]')?.dispatchEvent(new Event('change', { bubbles: true }));
    };

    document.addEventListener('click', (event) => {
        // Mode cycler (set <-> adjust): same outer chrome as the grid. Flip the
        // hidden value/label, then let the change handler apply the consequences.
        const modeCycle = event.target.closest('[data-price-mode-cycle]');

        if (modeCycle && modeCycle.closest('.prices')) {
            const hidden = modeCycle.closest('.mode-cycle').querySelector('[data-price-mode]');
            const next = hidden.value === 'adjust' ? 'price' : 'adjust';
            const label = modeCycle.dataset[next === 'adjust' ? 'labelAdjust' : 'labelPrice'] || next;

            hidden.value = next;
            modeCycle.textContent = label;
            modeCycle.title = label;
            hidden.dispatchEvent(new Event('change', { bubbles: true }));

            return;
        }

        // Sale cycler (amount <-> percent): which input of the sale the merchant types in; the other follows.
        const saleCycle = event.target.closest('[data-price-sale-by-cycle]');

        if (saleCycle && saleCycle.closest('.prices')) {
            const saleRow = saleCycle.closest('.price-row');

            saleRow.dataset.saleBy = saleBy(saleRow) === 'percent' ? 'amount' : 'percent';
            applySaleBy(saleRow);
            saleRow.querySelector(saleBy(saleRow) === 'percent' ? '[data-price-sale-percent]' : '[data-price-override]')?.focus();

            return;
        }

        // Apply-on cycler (net <-> gross): clickable like the grid quick edit.
        const targetCycle = event.target.closest('[data-price-target-cycle]');

        if (targetCycle && targetCycle.closest('.prices')) {
            const hidden = targetCycle.closest('.op-cycle').querySelector('[data-price-target]');
            const next = hidden.value === 'final' ? 'start' : 'final';
            const label = targetCycle.dataset[next === 'final' ? 'labelFinal' : 'labelStart'] || next;

            hidden.value = next;
            targetCycle.textContent = label;
            targetCycle.title = label;
            refreshAdjustFigures(targetCycle.closest('.price-row'));

            return;
        }

        const add = event.target.closest('[data-price-add]');

        if (add && add.closest('.prices')) {
            const root = add.closest('.prices');
            const row = insertRow(root);

            // The template's figures are the stored context's (a new product's are
            // neutral): a row added while the form's context differs asks at once,
            // as does one added while a variant's switch holds another choice.
            if (sendsContext(root) || variantMoved(root)) {
                refreshPreview(row, root);
            }

            return;
        }

        const copy = event.target.closest('[data-price-copy]');

        if (copy && copy.closest('.prices')) {
            copyRow(copy.closest('.price-row'), copy.closest('.prices'));

            return;
        }

        const remove = event.target.closest('[data-price-remove]');

        if (remove && remove.closest('.prices')) {
            remove.closest('.price-row').remove();
        }
    });

    // Initial fill: adjust rows render their final/after empty server-side (the
    // delta needs the base net), so derive them once the markup exists. The rows
    // rendered for a context the form no longer holds ask for the form's: those of
    // a product not saved yet, and a saved product's when its form, shown again
    // after a refused save or a reload, holds other memberships than it has stored.
    const initRows = () => {
        document.querySelectorAll('.prices .price-row[data-mode="adjust"]').forEach(refreshAdjustFigures);
        contextRows(document).forEach(([row, root]) => {
            if (sendsContext(root)) {
                refreshPreview(row, root);
            }
        });
        // A variant's rows rendered under the switch it stores, while its switch is shown holding another choice.
        variantRows(document).forEach(([row, root]) => {
            if (variantMoved(root)) {
                refreshPreview(row, root);
            }
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initRows);
    } else {
        initRows();
    }
})();

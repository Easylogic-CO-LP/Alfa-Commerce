/**
 * The browser's half of tests/item/item-showon-twins-suite.php: the product page's own scripts, run on the product
 * page's own markup, in a small document of their own.
 *
 * Reads one JSON object on stdin:
 *
 *   {"scripts": ["<path>", ...], "cases": [{"id": "...", "tree": <node>, "choose": [["opt[11]", "1101"], ...]}]}
 *
 * where a node is {"tag": "div", "attrs": [["name", "value"], ...], "children": [<node>, ...], "text": "..."} as the
 * suite parsed the page's markup. The scripts are loaded in the order given into one context that plays the window
 * (the ShowOn rule evaluator, state reader and engine, the product page's field script). For each case a document is
 * built from its tree, the page's ready event is fired (the engine binds the buy form and the add button is judged),
 * then each choice of "choose" is made the way a customer makes it: the radio checked or the list set, a change
 * event fired on it (the page's scripts hear it as in a browser: the add button is judged at once, the engine
 * evaluates on its next tick), then the waiting timers run.
 *
 * Writes one JSON array on stdout, one entry per case:
 *
 *   {"id": "...", "off": [12, 13], "posted": [["sel[10]", "1001"], ...], "disabled": true, "missing": ["Ribbon"]}
 *
 * off: the fields (data-showon-name) the engine switched off; posted: what the form sends, as a browser builds it
 * (an enabled control with a name: a checked radio, a list's value); disabled: the add button; missing: the names the
 * button's hint lists as still to choose.
 *
 *   node tests/item/item-showon-browser.js < cases.json
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
'use strict';

const fs = require('fs');
const vm = require('vm');

/* A selector the scripts ask: compound parts (tag, .class, [name], [name="value"]) joined by commas. */
function parseSelector(text) {
    const parts = [];
    let depth = 0;
    let quote = '';
    let start = 0;

    for (let i = 0; i < text.length; i++) {
        const c = text[i];

        if (quote) {
            if (c === quote) {
                quote = '';
            }
        } else if (c === '"' || c === '\'') {
            quote = c;
        } else if (c === '[') {
            depth++;
        } else if (c === ']') {
            depth--;
        } else if (c === ',' && depth === 0) {
            parts.push(text.slice(start, i));
            start = i + 1;
        }
    }

    parts.push(text.slice(start));

    return parts.map((part) => parseCompound(part.trim()));
}

function parseCompound(text) {
    const compound = { tag: null, classes: [], attrs: [] };
    let i = 0;
    const tag = /^[a-zA-Z][\w-]*/.exec(text);

    if (tag) {
        compound.tag = tag[0].toLowerCase();
        i = tag[0].length;
    }

    while (i < text.length) {
        const c = text[i];

        if (c === '.') {
            const name = /^[\w-]+/.exec(text.slice(i + 1));
            compound.classes.push(name[0]);
            i += 1 + name[0].length;
        } else if (c === '[') {
            let j = i + 1;
            let quote = '';

            while (j < text.length && (quote || text[j] !== ']')) {
                if (quote && text[j] === quote) {
                    quote = '';
                } else if (!quote && (text[j] === '"' || text[j] === '\'')) {
                    quote = text[j];
                }

                j++;
            }

            const inner = text.slice(i + 1, j);
            const eq = inner.indexOf('=');

            if (eq === -1) {
                compound.attrs.push({ name: inner.trim(), value: null });
            } else {
                let value = inner.slice(eq + 1).trim();

                if ((value[0] === '"' || value[0] === '\'') && value[value.length - 1] === value[0]) {
                    value = value.slice(1, -1);
                }

                compound.attrs.push({ name: inner.slice(0, eq).trim(), value: value });
            }

            i = j + 1;
        } else {
            throw new Error('selector not understood: ' + text);
        }
    }

    return compound;
}

function matchesCompound(el, compound) {
    if (compound.tag !== null && el.localName !== compound.tag) {
        return false;
    }

    for (const name of compound.classes) {
        if (!el.classList.contains(name)) {
            return false;
        }
    }

    for (const attr of compound.attrs) {
        if (!el.hasAttribute(attr.name)) {
            return false;
        }

        if (attr.value !== null && el.getAttribute(attr.name) !== attr.value) {
            return false;
        }
    }

    return true;
}

function matches(el, selector) {
    return parseSelector(selector).some((compound) => matchesCompound(el, compound));
}

/* Event dispatch: capture listeners from the document down, then the target's and, when it bubbles, its ancestors'. */
function dispatch(target, event) {
    const path = [];

    for (let node = target; node; node = node.parentNode) {
        path.push(node);
    }

    Object.defineProperty(event, 'target', { value: target, configurable: true });

    for (let i = path.length - 1; i >= 0; i--) {
        path[i].fire(event, true);
    }

    for (let i = 0; i < path.length; i++) {
        path[i].fire(event, false);

        if (!event.bubbles) {
            break;
        }
    }

    return true;
}

class Container {
    constructor() {
        this.children = [];
        this.parentNode = null;
        this.listeners = [];
    }

    append(child) {
        child.parentNode = this;
        this.children.push(child);
    }

    get parentElement() {
        return this.parentNode instanceof Element ? this.parentNode : null;
    }

    descendants() {
        const all = [];
        const walk = (node) => {
            for (const child of node.children) {
                all.push(child);
                walk(child);
            }
        };

        walk(this);

        return all;
    }

    querySelectorAll(selector) {
        const compounds = parseSelector(selector);

        return this.descendants().filter((el) => compounds.some((compound) => matchesCompound(el, compound)));
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] || null;
    }

    contains(other) {
        for (let node = other; node; node = node.parentNode) {
            if (node === this) {
                return true;
            }
        }

        return false;
    }

    addEventListener(type, listener, capture) {
        this.listeners.push({ type: type, listener: listener, capture: !!capture });
    }

    removeEventListener() {
    }

    dispatchEvent(event) {
        return dispatch(this, event);
    }

    fire(event, capture) {
        for (const entry of this.listeners.slice()) {
            if (entry.type === event.type && entry.capture === capture) {
                Object.defineProperty(event, 'currentTarget', { value: this, configurable: true });
                entry.listener.call(this, event);
            }
        }
    }
}

class Element extends Container {
    constructor(tag, attrs) {
        super();
        this.localName = tag.toLowerCase();
        this.tagName = tag.toUpperCase();
        this.attrs = new Map(attrs);
        this.text = '';
        this.textContent = '';
        this.title = '';
        this.checkedState = this.attrs.has('checked');
        this.selectedState = this.attrs.has('selected');
        this.dataset = new Proxy({}, {
            get: (target, key) => this.getAttribute('data-' + String(key).replace(/[A-Z]/g, (c) => '-' + c.toLowerCase())) ?? undefined,
            set: (target, key, value) => {
                this.setAttribute('data-' + String(key).replace(/[A-Z]/g, (c) => '-' + c.toLowerCase()), value);

                return true;
            },
        });
        const element = this;
        this.classList = {
            contains: (name) => element.classes().includes(name),
            add: (name) => {
                if (!element.classes().includes(name)) {
                    element.setAttribute('class', element.classes().concat([name]).join(' '));
                }
            },
            remove: (name) => element.setAttribute('class', element.classes().filter((c) => c !== name).join(' ')),
        };
    }

    classes() {
        return (this.getAttribute('class') || '').split(/\s+/).filter(Boolean);
    }

    get attributes() {
        return Array.from(this.attrs, ([name, value]) => ({ name: name, value: value }));
    }

    getAttribute(name) {
        return this.attrs.has(name) ? this.attrs.get(name) : null;
    }

    setAttribute(name, value) {
        this.attrs.set(name, String(value));
    }

    removeAttribute(name) {
        this.attrs.delete(name);
    }

    hasAttribute(name) {
        return this.attrs.has(name);
    }

    get hidden() {
        return this.attrs.has('hidden');
    }

    set hidden(value) {
        if (value) {
            this.setAttribute('hidden', '');
        } else {
            this.removeAttribute('hidden');
        }
    }

    get disabled() {
        return this.attrs.has('disabled');
    }

    set disabled(value) {
        if (value) {
            this.setAttribute('disabled', '');
        } else {
            this.removeAttribute('disabled');
        }
    }

    get type() {
        if (this.localName === 'select') {
            return this.multiple ? 'select-multiple' : 'select-one';
        }

        return (this.getAttribute('type') || (this.localName === 'input' ? 'text' : '')).toLowerCase();
    }

    get multiple() {
        return this.attrs.has('multiple');
    }

    get options() {
        return this.localName === 'select' ? this.querySelectorAll('option') : undefined;
    }

    get selectedOptions() {
        return this.localName === 'select' ? this.options.filter((option) => option.selected) : undefined;
    }

    get checked() {
        return this.checkedState;
    }

    set checked(value) {
        this.checkedState = !!value;
    }

    get selected() {
        if (this.localName !== 'option') {
            return false;
        }

        const select = this.closest('select');

        if (!select || select.multiple) {
            return this.selectedState;
        }

        const options = select.options;
        const chosen = options.filter((option) => option.selectedState);
        const current = chosen.length ? chosen[chosen.length - 1] : options.find((option) => !option.disabled);

        return current === this;
    }

    set selected(value) {
        const select = this.closest('select');

        if (value && select && !select.multiple) {
            select.options.forEach((option) => {
                option.selectedState = false;
            });
        }

        this.selectedState = !!value;
    }

    get value() {
        if (this.localName === 'select') {
            const chosen = this.options.find((option) => option.selected);

            return chosen ? chosen.value : '';
        }

        if (this.localName === 'option') {
            return this.attrs.has('value') ? this.attrs.get('value') : this.text.trim();
        }

        if (this.localName === 'input' && (this.type === 'radio' || this.type === 'checkbox')) {
            return this.attrs.has('value') ? this.attrs.get('value') : 'on';
        }

        return this.attrs.has('value') ? this.attrs.get('value') : this.text;
    }

    set value(value) {
        if (this.localName === 'select') {
            const option = this.options.find((candidate) => candidate.value === String(value));

            if (option) {
                option.selected = true;
            }

            return;
        }

        this.setAttribute('value', value);
    }

    get isConnected() {
        let node = this;

        while (node.parentNode) {
            node = node.parentNode;
        }

        return node instanceof Document;
    }

    closest(selector) {
        for (let node = this; node instanceof Element; node = node.parentNode) {
            if (matches(node, selector)) {
                return node;
            }
        }

        return null;
    }
}

class Document extends Container {
    constructor() {
        super();
        this.readyState = 'loading';
    }
}

function build(node) {
    const el = new Element(node.tag, node.attrs || []);

    el.text = node.text || '';

    for (const child of node.children || []) {
        el.append(build(child));
    }

    return el;
}

/* What the form sends, as a browser builds it: every enabled control with a name, a radio only when checked. */
function posted(form) {
    const pairs = [];

    for (const control of form.querySelectorAll('input, select, textarea')) {
        const name = control.getAttribute('name');

        if (!name || control.disabled) {
            continue;
        }

        if ((control.type === 'radio' || control.type === 'checkbox') && !control.checked) {
            continue;
        }

        if (control.type === 'button' || control.type === 'submit') {
            continue;
        }

        pairs.push([name, control.value]);
    }

    return pairs;
}

/*
 * A choice made the way a customer makes it: the list set, or the radio of that value checked and its group's others
 * not; then the change event the browser fires on the control the customer touched.
 */
function choose(form, name, value) {
    const controls = form.querySelectorAll('[name="' + name + '"]');
    let touched = null;

    for (const control of controls) {
        if (control.localName === 'select') {
            control.value = value === null ? '' : value;
            touched = control;
        } else if (control.type === 'radio') {
            control.checked = value !== null && control.value === String(value);

            if (control.checked) {
                touched = control;
            }
        }
    }

    if (touched === null) {
        throw new Error('no control to choose ' + name + ' = ' + value);
    }

    touched.dispatchEvent(new Event('change', { bubbles: true }));
}

const input = JSON.parse(fs.readFileSync(0, 'utf8'));
const results = [];

for (const testCase of input.cases) {
    const document = new Document();
    const timers = [];
    const runTimers = () => {
        while (timers.length) {
            timers.shift()();
        }
    };
    const sandbox = {
        document: document,
        CustomEvent: CustomEvent,
        Event: Event,
        console: console,
        Map: Map,
        URLSearchParams: URLSearchParams,
        setTimeout: (fn) => {
            timers.push(fn);

            return timers.length;
        },
        clearTimeout: () => {},
    };

    sandbox.window = sandbox;
    vm.createContext(sandbox);

    document.append(build(testCase.tree));

    for (const script of input.scripts) {
        vm.runInContext(fs.readFileSync(script, 'utf8'), sandbox, { filename: script });
    }

    document.readyState = 'complete';
    document.dispatchEvent(new Event('DOMContentLoaded'));
    runTimers();

    const form = document.querySelector('form');

    for (const [name, value] of testCase.choose || []) {
        choose(form, name, value);
        runTimers();
    }

    const button = document.querySelector('[data-action="cart-add"]');
    const box = document.querySelector('[data-required-hint-box]');
    const prefix = button ? (button.dataset.requiredHintPrefix || '') : '';
    const hint = box && !box.hidden ? String(box.textContent) : '';

    results.push({
        id: testCase.id,
        off: document.querySelectorAll('[data-showon-name][data-showon-off]').map((el) => Number(el.getAttribute('data-showon-name'))).sort((a, b) => a - b),
        posted: posted(form),
        disabled: button ? button.disabled : null,
        missing: hint === '' ? [] : hint.slice(prefix.length).split(', ').filter(Boolean).sort(),
    });
}

process.stdout.write(JSON.stringify(results));

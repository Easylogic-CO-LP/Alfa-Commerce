/**
 * The browser's half of tests/item/product-sections-tab-suite.php: the Variables panel's own script
 * (media/js/admin/section-variables.js), run on a page of the product form's Sections tab, in a small document of its
 * own, with Joomla's editor API played by a register of editors.
 *
 * Reads one JSON object on stdin:
 *
 *   {"script": "<path>", "cases": [{"id": "...", "tree": <node>, "editors": ["<id>", ...], "steps": [<step>, ...]}]}
 *
 * where a node is {"tag": "div", "attrs": [["name", "value"], ...], "children": [<node>, ...]} as the suite parsed the
 * page's markup (a template's children are its content). The script is loaded once per case, the page's ready event
 * fired, then each step played:
 *
 *   {"do": "add", "group": "sections2"}   a row added with +, as Joomla's subform script adds it: the template's
 *                                         content cloned, the group and the ids and names of its named elements
 *                                         renamed to the new group (Joomla's fixUniqueAttributes), the row put last,
 *                                         its editors registered under their new ids
 *   {"do": "move", "group": "sections0", "after": "sections2"}  a row dragged after another
 *   {"do": "tab", "editor": "<id>"}        the language tab of that editor opened, the others of its tab set closed
 *   {"do": "click", "group": "sections1"}  a variable of that row's panel pressed (pointerdown, then click): Joomla's
 *                                         editor script puts the button's text in the active editor
 *   {"do": "click", "group": ""}           a variable of the page's panel outside any row (a section's screen)
 *
 * Writes one JSON array on stdout, one entry per case: {"id": "...", "put": [["<editor id>", "<text>"], ...]}, the
 * editor each click put its variable in and what it put.
 *
 *   node tests/item/section-variables-browser.js < cases.json
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */
'use strict';

const fs = require('fs');
const vm = require('vm');

/* A compound selector: tag, .class, [name], [name="value"]. */
function parseCompound(text) {
    const compound = { tag: null, classes: [], attrs: [] };
    const tag = /^[a-zA-Z][\w-]*/.exec(text);
    let rest = text;

    if (tag) {
        compound.tag = tag[0].toLowerCase();
        rest = text.slice(tag[0].length);
    }

    const part = /\.([\w-]+)|\[([\w-]+)(?:="([^"]*)")?\]/g;
    let found;

    while ((found = part.exec(rest)) !== null) {
        if (found[1] !== undefined) {
            compound.classes.push(found[1]);
        } else {
            compound.attrs.push([found[2], found[3]]);
        }
    }

    return compound;
}

/* A selector list: each selector its compounds from the right, with the combinator before each. */
function parseSelector(text) {
    return text.split(',').map((one) => {
        const tokens = one.trim().replace(/\s*>\s*/g, ' > ').split(/\s+/);
        const chain = [];
        let combinator = ' ';

        for (let i = tokens.length - 1; i >= 0; i--) {
            if (tokens[i] === '>') {
                continue;
            }

            chain.push({ compound: parseCompound(tokens[i]), combinator });
            combinator = tokens[i - 1] === '>' ? '>' : ' ';
        }

        return chain;
    });
}

function matchesCompound(element, compound) {
    if (!element || !element.tagName) {
        return false;
    }

    if (compound.tag && element.tagName.toLowerCase() !== compound.tag) {
        return false;
    }

    const classes = (element.getAttribute('class') || '').split(/\s+/);

    if (!compound.classes.every((name) => classes.includes(name))) {
        return false;
    }

    return compound.attrs.every(([name, value]) => element.hasAttribute(name) && (value === undefined || element.getAttribute(name) === value));
}

function matchesChain(element, chain, index) {
    if (!matchesCompound(element, chain[index].compound)) {
        return false;
    }

    if (index === chain.length - 1) {
        return true;
    }

    if (chain[index].combinator === '>') {
        return matchesChain(element.parentNode, chain, index + 1);
    }

    for (let up = element.parentNode; up; up = up.parentNode) {
        if (matchesChain(up, chain, index + 1)) {
            return true;
        }
    }

    return false;
}

class Node {
    constructor(tag) {
        this.tagName = tag ? tag.toUpperCase() : null;
        this.attrs = new Map();
        this.children = [];
        this.parentNode = null;
        this.content = tag === 'template' ? new Node(null) : null;
        this.value = '';
        this.hidden = false;
        this.listeners = {};
    }

    getAttribute(name) {
        return this.attrs.has(name) ? this.attrs.get(name) : null;
    }

    setAttribute(name, value) {
        this.attrs.set(name, String(value));
    }

    hasAttribute(name) {
        return this.attrs.has(name);
    }

    removeAttribute(name) {
        this.attrs.delete(name);
    }

    get id() {
        return this.getAttribute('id') || '';
    }

    set id(value) {
        this.setAttribute('id', value);
    }

    get name() {
        return this.getAttribute('name') || '';
    }

    set name(value) {
        this.setAttribute('name', value);
    }

    appendChild(child) {
        if (child.parentNode) {
            child.parentNode.children = child.parentNode.children.filter((other) => other !== child);
        }

        child.parentNode = this;
        this.children.push(child);

        return child;
    }

    insertAfter(child, reference) {
        if (child.parentNode) {
            child.parentNode.children = child.parentNode.children.filter((other) => other !== child);
        }

        child.parentNode = this;
        this.children.splice(this.children.indexOf(reference) + 1, 0, child);
    }

    contains(other) {
        for (let at = other; at; at = at.parentNode) {
            if (at === this) {
                return true;
            }
        }

        return false;
    }

    matches(selector) {
        return parseSelector(selector).some((chain) => matchesChain(this, chain, 0));
    }

    closest(selector) {
        for (let at = this; at && at.tagName; at = at.parentNode) {
            if (at.matches(selector)) {
                return at;
            }
        }

        return null;
    }

    descendants() {
        const out = [];
        const walk = (node) => node.children.forEach((child) => {
            out.push(child);
            walk(child);
        });

        walk(this);

        return out;
    }

    querySelectorAll(selector) {
        const chains = parseSelector(selector);

        return this.descendants().filter((node) => chains.some((chain) => matchesChain(node, chain, 0)));
    }

    querySelector(selector) {
        return this.querySelectorAll(selector)[0] || null;
    }

    addEventListener(type, listener) {
        (this.listeners[type] = this.listeners[type] || []).push(listener);
    }

    cloneNode() {
        const copy = new Node(this.tagName ? this.tagName.toLowerCase() : null);
        this.attrs.forEach((value, name) => copy.setAttribute(name, value));
        this.children.forEach((child) => copy.appendChild(child.cloneNode()));

        if (this.content) {
            this.content.children.forEach((child) => copy.content.appendChild(child.cloneNode()));
        }

        return copy;
    }
}

function build(tree) {
    const node = new Node(tree.tag);
    tree.attrs.forEach(([name, value]) => node.setAttribute(name, value));
    tree.children.forEach((child) => (node.content || node).appendChild(build(child)));

    return node;
}

function play(source, testCase) {
    const body = build(testCase.tree);
    const listeners = {};
    const put = [];
    const editors = { instances: {}, active: null };

    const register = (id) => {
        editors.instances[id] = { getId: () => id, getValue: () => '', replaceSelection: (text) => put.push([id, text]) };
    };

    editors.setActive = (id) => {
        editors.active = editors.instances[id] || null;
    };

    testCase.editors.forEach(register);

    const document = {
        readyState: 'complete',
        body,
        getElementById: (id) => body.descendants().find((node) => node.id === id) || null,
        querySelector: (selector) => body.querySelector(selector),
        querySelectorAll: (selector) => body.querySelectorAll(selector),
        addEventListener: (type, listener) => {
            (listeners[type] = listeners[type] || []).push(listener);
        },
    };

    const context = {
        document,
        window: {},
        console,
        setTimeout,
        clearTimeout,
        Promise,
        Joomla: { Text: { _: (key) => key } },
        Alfa: { refusal: { show() {}, clear() {} } },
        __editorApi: { JoomlaEditor: editors },
    };
    context.window = context;

    // The script asks Joomla's import map for the editor API; here the register plays it.
    vm.runInNewContext(source.replace("import('editor-api')", 'Promise.resolve(__editorApi)'), context);

    const fire = (type, target) => (listeners[type] || []).forEach((listener) => listener({ type, target }));

    // Joomla's editor script, on a click of an editor button: its action on the active editor.
    const click = (button) => {
        fire('pointerdown', button);
        fire('click', button);

        const options = JSON.parse(button.getAttribute('data-joomla-editor-button-options') || '{}');

        if (editors.active) {
            editors.active.replaceSelection(options.content || '');
        } else {
            put.push(['', options.content || '']);
        }
    };

    const rowOf = (group) => body.querySelectorAll('.subform-repeatable-group').find((row) => row.getAttribute('data-group') === group);

    const steps = () => {
        testCase.steps.forEach((step) => {
            if (step.do === 'add') {
                const template = body.querySelector('template');
                const row = template.content.children[0].cloneNode();
                const old = row.getAttribute('data-group');

                row.setAttribute('data-group', step.group);
                row.descendants().forEach((node) => {
                    if (node.hasAttribute('name')) {
                        const name = node.getAttribute('name').replace('[' + old + '][', '[' + step.group + '][');
                        node.setAttribute('name', name);

                        if (node.hasAttribute('id')) {
                            node.id = name.replace(/\[\]$/, '').replace(/\]\[/g, '__').replace(/\[/g, '_').replace(/\]/g, '').replace(/\W/g, '_');
                        }
                    }
                });
                template.parentNode.insertAfter(row, body.querySelectorAll('.subform-repeatable-group').pop());
                row.querySelectorAll('textarea').forEach((textarea) => register(textarea.id));
            } else if (step.do === 'move') {
                const row = rowOf(step.group);
                row.parentNode.insertAfter(row, rowOf(step.after));
            } else if (step.do === 'tab') {
                const tab = document.getElementById(step.editor).closest('joomla-tab-element');
                tab.parentNode.children.forEach((other) => other.removeAttribute('active'));
                tab.setAttribute('active', '');
            } else if (step.do === 'click') {
                const scope = step.group === '' ? body.querySelectorAll('[data-section-variables]').find((panel) => !panel.closest('.subform-repeatable-group')) : rowOf(step.group);
                click(scope.querySelector('.alfa-variable-main'));
            }
        });

        return { id: testCase.id, put };
    };

    // The editor API arrives as a module does, after the script's first turn.
    return Promise.resolve().then(() => Promise.resolve()).then(steps);
}

const input = JSON.parse(fs.readFileSync(0, 'utf8'));
const source = fs.readFileSync(input.script, 'utf8');

Promise.all(input.cases.map((testCase) => play(source, testCase))).then((results) => {
    process.stdout.write(JSON.stringify(results));
});

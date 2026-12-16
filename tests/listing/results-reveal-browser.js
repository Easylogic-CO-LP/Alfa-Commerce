/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The browser's half of tests/listing/results-reveal-suite.php: a listing page laid out in memory, the shop's own
 * header-offset.js and list-form.js run on it in node, and where the page's scroll ends.
 *
 * Reads {scripts, cases} as JSON on stdin and writes one result per case as JSON on stdout. Each case is a page of
 * fixed boxes in document order: an optional header (sticky with a CSS top, as Chameleon's .tpl-sticky folds its top
 * band away with top: -74px, or fixed), and the shop's wrapper (#alfa-app) holding an optional listing form
 * (form#adminForm, the search, the sort and the number per page) and the results region ([data-results]). A box's
 * place in the window is worked out from the page's scroll as a browser places it: a box in the flow moves with the
 * page, a sticky one stops at its top, a fixed one stays. The scripts are run as the page loads them, in a context of
 * their own per case; a marked page (data-results-reveal) is revealed at once (the document is complete), a filter
 * swap by the alfa:results:updated event on the wrapper. Animation frames are run 16 ms apart until none is asked for.
 *
 *   result: {id, scrollY, moved, frames, formTop, regionTop, headerBottom, focused}
 */
'use strict';

const fs = require('fs');
const vm = require('vm');

const input = JSON.parse(fs.readFileSync(0, 'utf8'));
const sources = input.scripts.map((file) => [file, fs.readFileSync(file, 'utf8')]);

/**
 * One page in memory and its window, with the scripts run on it.
 *
 * @param {object} page The case.
 *
 * @return {object} The case's result.
 */
function run(page) {
    const win = {
        scrollY: page.scrollY,
        innerHeight: page.innerHeight,
        innerWidth: 1000,
        listeners: {},
    };
    const frames = [];
    let frameIds = 0;
    let ran = 0;

    // == the elements ==================================================================================
    class Element {
        constructor(tag, options) {
            this.tagName = tag.toUpperCase();
            this.id = options.id || '';
            this.attrs = Object.assign({}, options.attrs || {});
            this.children = [];
            this.parentNode = null;
            this.layout = options.layout || null;
            this.css = Object.assign({ position: 'static', display: 'block', visibility: 'visible', scrollMarginTop: '0px', vars: {} }, options.css || {});
        }

        append(child) {
            child.parentNode = this;
            this.children.push(child);

            return child;
        }

        contains(other) {
            for (let node = other; node; node = node.parentNode) {
                if (node === this) {
                    return true;
                }
            }

            return false;
        }

        // Compound selectors of a tag, ids, classes and attributes, as the scripts write them; any other matches nothing.
        matches(selector) {
            const found = /^([a-zA-Z]*)((?:#[\w-]+|\.[\w-]+|\[[\w-]+(?:="[^"\]]*")?\])*)$/.exec(selector);

            if (!found) {
                return false;
            }

            if (found[1] && found[1].toUpperCase() !== this.tagName) {
                return false;
            }

            return (found[2].match(/#[\w-]+|\.[\w-]+|\[[^\]]+\]/g) || []).every((part) => {
                if (part[0] === '#') {
                    return this.id === part.slice(1);
                }

                if (part[0] === '.') {
                    return String(this.attrs.class || '').split(/\s+/).includes(part.slice(1));
                }

                const [, name, value] = /^\[([\w-]+)(?:="([^"]*)")?\]$/.exec(part);

                return name in this.attrs && (value === undefined || this.attrs[name] === value);
            });
        }

        closest(selector) {
            for (let node = this; node; node = node.parentNode) {
                if (node.matches && node.matches(selector)) {
                    return node;
                }
            }

            return null;
        }

        querySelectorAll(selector) {
            const out = [];
            const walk = (node) => node.children.forEach((child) => {
                if (child.matches(selector)) {
                    out.push(child);
                }

                walk(child);
            });
            walk(this);

            return out;
        }

        querySelector(selector) {
            return this.querySelectorAll(selector)[0] || null;
        }

        compareDocumentPosition(other) {
            if (this.contains(other)) {
                return 16 | 4;
            }

            const order = [];
            const walk = (node) => {
                order.push(node);
                node.children.forEach(walk);
            };
            walk(doc.body);

            return order.indexOf(other) > order.indexOf(this) ? 4 : 2;
        }

        // Where the box is in the window now: in the flow it moves with the page, sticky it stops at its top, fixed
        // it stays where it is fixed.
        getBoundingClientRect() {
            const box = this.layout;

            if (!box) {
                return { top: 0, bottom: 0, left: 0, right: 0, height: 0, width: 0 };
            }

            const inFlow = box.docTop - win.scrollY;
            const top = this.css.position === 'fixed' ? box.fixedTop : this.css.position === 'sticky' ? Math.max(inFlow, box.stickyTop) : inFlow;

            return { top, bottom: top + box.height, left: 0, right: 1000, height: box.height, width: 1000 };
        }

        focus() {
            doc.activeElement = this;
        }

        getAttribute(name) {
            return name in this.attrs ? this.attrs[name] : null;
        }

        setAttribute(name, value) {
            this.attrs[name] = String(value);
        }

        removeAttribute(name) {
            delete this.attrs[name];
        }

        addEventListener() {}

        removeEventListener() {}
    }

    // == the page ======================================================================================
    const doc = {
        readyState: 'complete',
        activeElement: null,
        listeners: {},
        body: new Element('body', {}),
        addEventListener(name, listener) {
            (this.listeners[name] = this.listeners[name] || []).push(listener);
        },
        removeEventListener() {},
        querySelector(selector) {
            return this.body.matches(selector) ? this.body : this.body.querySelector(selector);
        },
        querySelectorAll(selector) {
            return this.body.querySelectorAll(selector);
        },
        // A walk in document order: an accepted node is given and its subtree walked, a skipped one walked without
        // being given, a rejected one left with its subtree.
        createTreeWalker(root, show, filter) {
            const queue = [];
            const visit = (node) => node.children.forEach((child) => {
                const verdict = filter.acceptNode(child);

                if (verdict === 1) {
                    queue.push(child);
                }

                if (verdict !== 2) {
                    visit(child);
                }
            });
            visit(root);

            return { nextNode: () => queue.shift() || null };
        },
    };
    doc.scrollingElement = { scrollHeight: page.pageHeight, clientHeight: page.innerHeight };
    doc.documentElement = doc.scrollingElement;

    if (page.header) {
        const fixed = page.header.position === 'fixed';
        doc.body.append(new Element('div', {
            attrs: { class: 'tpl-sticky' },
            css: { position: page.header.position },
            layout: { docTop: fixed ? -10000 : 0, height: page.header.height, stickyTop: page.header.top, fixedTop: page.header.top },
        }));
    }

    // A form#adminForm of another part of the page, before the shop's root and outside it (page.stray).
    if (page.stray) {
        doc.body.append(new Element('form', { id: 'adminForm', layout: { docTop: page.stray.docTop, height: page.stray.height } }));
    }

    // The listing's root: the component's wrapper (its id and the shop's class), or a module's outer element (the class
    // alone, page.root 'module').
    const app = doc.body.append(new Element('div', page.root === 'module' ? { attrs: { class: 'alfa-app' } } : { id: 'alfa-app', attrs: { class: 'alfa-app' } }));
    const form = page.form
        ? app.append(new Element('form', { id: 'adminForm', css: { position: page.form.position || 'static' }, layout: { docTop: page.form.docTop, height: page.form.height } }))
        : null;
    const regionAttrs = { 'data-results': '', tabindex: '-1' };

    if (page.trigger === 'load') {
        regionAttrs['data-results-reveal'] = '';
    }

    const regionCss = {};

    if (page.stated !== null) {
        regionCss.vars = { '--alfa-scroll-offset': page.stated + 'px' };
        regionCss.scrollMarginTop = page.stated + 'px';
    }

    const region = app.append(new Element('section', { attrs: regionAttrs, css: regionCss, layout: { docTop: page.region.docTop, height: page.region.height } }));

    // == the window ====================================================================================
    Object.assign(win, {
        document: doc,
        Math,
        JSON,
        Node: { DOCUMENT_POSITION_PRECEDING: 2, DOCUMENT_POSITION_FOLLOWING: 4, DOCUMENT_POSITION_CONTAINED_BY: 16 },
        NodeFilter: { SHOW_ELEMENT: 1, FILTER_ACCEPT: 1, FILTER_REJECT: 2, FILTER_SKIP: 3 },
        HTMLFormElement: { prototype: { submit() {} } },
        WeakSet,
        performance: { getEntriesByType: () => [{ type: 'navigate' }] },
        getComputedStyle(node) {
            const css = node.css || {};
            // A custom property is inherited: the nearest one up the tree.
            const inherited = (name) => {
                for (let at = node; at; at = at.parentNode) {
                    if (at.css && at.css.vars && name in at.css.vars) {
                        return at.css.vars[name];
                    }
                }

                return '';
            };

            return {
                position: css.position || 'static',
                display: css.display || 'block',
                visibility: css.visibility || 'visible',
                scrollMarginTop: css.scrollMarginTop || '0px',
                getPropertyValue: inherited,
            };
        },
        matchMedia: () => ({ matches: page.reduced }),
        scrollTo(options) {
            win.scrollY = Math.max(0, Math.min(page.pageHeight - page.innerHeight, options.top));
        },
        requestAnimationFrame(callback) {
            frames.push([++frameIds, callback]);

            return frameIds;
        },
        cancelAnimationFrame(id) {
            const at = frames.findIndex((frame) => frame[0] === id);

            if (at >= 0) {
                frames.splice(at, 1);
            }
        },
        addEventListener(name, listener) {
            (win.listeners[name] = win.listeners[name] || []).push(listener);
        },
        removeEventListener() {},
    });
    win.window = win;

    const context = vm.createContext(win);
    sources.forEach(([file, source]) => vm.runInContext(source, context, { filename: file }));

    if (page.trigger === 'swap') {
        (doc.listeners['alfa:results:updated'] || []).forEach((listener) => listener({ target: app }));
    }

    const start = win.scrollY;
    let now = 1000;

    while (frames.length > 0 && ran < 600) {
        const due = frames.splice(0, frames.length);
        now += 16;
        ran++;
        due.forEach(([, callback]) => callback(now));
    }

    const header = doc.body.querySelector('div');

    return {
        id: page.id,
        scrollY: Math.round(win.scrollY * 100) / 100,
        moved: win.scrollY !== page.scrollY || start !== page.scrollY,
        frames: ran,
        formTop: form ? Math.round(form.getBoundingClientRect().top * 100) / 100 : null,
        regionTop: Math.round(region.getBoundingClientRect().top * 100) / 100,
        headerBottom: page.header && header && header.id !== 'alfa-app' ? Math.round(header.getBoundingClientRect().bottom * 100) / 100 : null,
        focused: doc.activeElement === region,
    };
}

process.stdout.write(JSON.stringify(input.cases.map(run)));

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The listing form submits only the state it actually holds.
 *
 * Searchtools renders every declared filter as a control, empty or not, so a plain submit
 * serialises `filter[price_min]=&filter[price_max]=&filter[stock]=...` alongside the one field
 * the shopper touched. Those are crawlable URLs the site publishes about ITSELF, and each
 * combination is a separate address for the same result set: the same index-bloat concern
 * that gave UrlListModel its filter-key whitelist, arriving through the form instead of
 * through pagination. So empty controls are disabled for the duration of the submit.
 *
 * BOUND TO A LIFECYCLE, NOT TO A MOMENT. This behaviour used to be an inline script that ran
 * once on DOMContentLoaded and captured the form node it found. A filters module re-renders
 * the listing by replacing `#alfa-app`'s innerHTML, which destroys that node: from the first
 * dynamic filter apply onward the replacement form had no override at all, and every search
 * submitted from it published the six empty parameters again. `joomla:updated` is the CMS's
 * own signal for a replaced subtree and the module already dispatches it immediately after the
 * swap, so initialisation follows the DOM rather than the page load.
 *
 * IDEMPOTENT, AND KEYED ON THE NODE. Installation is remembered in a WeakSet rather than in a
 * data-attribute. An attribute would also work against today's swap, because the markup comes
 * from a fresh server render and the server never emits such an attribute, but it ties that to
 * remaining true. A WeakSet cannot be serialised into HTML at all, so it stays correct if
 * anything ever round-trips this subtree through its own innerHTML, where an attribute would
 * come back set on a node whose listeners did not.
 *
 * THE RESULTS ARE BROUGHT TO THE SHOPPER. revealResults() brings the top of the list right under the page's sticky
 * header every time a new result set comes in: the listing's form (the search, the sort and the number per page) when
 * it stands right above the results region (`[data-results]`, the pagination and the list), else the region itself
 * (headOf()). Brought alone, the region left the form just above it, behind the header. Nothing moves when that top is
 * in view already: below the header and no lower than 40% of the window's height, which is where it is for most live
 * filtering, the filters sitting beside the results. Otherwise the page glides there in one
 * movement (glide()), instantly under prefers-reduced-motion. On a page the server marked the region takes the focus
 * without scrolling, so keyboard and screen-reader users land on the results and hear the region's name, the
 * pagination's count. After a filters module's swap the focus stays on the control the shopper is on (a ticked
 * option, in the panel or in the column beside the results); the module tells a screen reader the new count through
 * its own status line. The header's height is the template's --alfa-scroll-offset when the template sets it; when it
 * does not, it is measured (Alfa.headerOffset(), header-offset.js) on every frame of the movement, so a header that
 * folds while the page goes down, or comes back while it goes up, is followed as it changes and the movement ends
 * right under what stays of it, with no correction afterwards. It runs once for each new result set: after a
 * filters module's swap (`alfa:results:updated`), and on a page the server marked (`data-results-reveal`: a later page
 * reached by its link, a submitted filter), once its layout is final (the window's load), unless the shopper came back
 * to that page by a reload or the back button. Never on `joomla:updated` alone or on a card's reload: a variant or a
 * quantity changed in a card is the same results, and moves nothing.
 */

(function () {
    'use strict';

    var FORM_SELECTOR = 'form#adminForm';
    var STRIPPED = 'data-list-stripped';
    var REGION_SELECTOR = '[data-results]';
    var MARKED_SELECTOR = '[data-results][data-results-reveal]';

    /** How far down the window, as a share of its height, the results' top still counts as in view. */
    var IN_VIEW = 0.4;

    /** How long the header must hold still, in ms, once the movement's time is over, for the movement to end. */
    var SETTLE = 200;

    /** The longest the movement goes on following the header after its own time, in ms. */
    var FOLLOW_MAX = 1000;

    /** How often, in ms, the movement looks again for the elements the header is made of (Alfa.headerBoxes()). */
    var BOXES_AGAIN = 100;

    /** Forms whose behaviour is already installed. Entries die with their nodes. */
    var installed = new WeakSet();

    /**
     * Install the submit behaviour on one listing form.
     *
     * @param {HTMLFormElement} form
     */
    function install(form) {
        if (installed.has(form)) {
            return;
        }

        installed.add(form);

        // Override both programmatic submit() calls and native form submissions
        // so empty fields are stripped from the URL in both cases.
        var nativeSubmit = HTMLFormElement.prototype.submit;

        // A CHANGED KEYWORD IS A NEW SEARCH, and a new search means relevance order and
        // page one. Searchtools' hidden ordering/limitstart fields would otherwise ride
        // along and silently pin the previous sort (the engine's ranking survives only
        // when no explicit ordering travels) and the previous page. "Changed" is observed
        // against the value the page RENDERED (a fact, never an inference); re-submitting
        // the same keyword keeps the shopper's chosen sort untouched.
        //
        // Read per install, not once per page: after a dynamic re-render the rendered
        // keyword and ordering are the NEW form's, which is exactly what "what the page
        // rendered" has to mean for the form the shopper is now looking at.
        var searchField = form.querySelector('[name="filter[search]"]');
        var renderedKeyword = searchField ? searchField.value.trim() : '';
        var orderField = form.querySelector('[name="list[fullordering]"]');
        var renderedOrdering = orderField ? orderField.value : '';

        var stripEmptyFields = function () {
            form.querySelectorAll('input, select, textarea').forEach(function (field) {
                if (field.name && field.value.trim() === '') {
                    field.disabled = true;
                    field.setAttribute(STRIPPED, '');
                }
            });

            if (searchField && searchField.value.trim() !== renderedKeyword) {
                form.querySelectorAll('[name="limitstart"]').forEach(function (field) {
                    field.disabled = true;
                    field.setAttribute(STRIPPED, '');
                });

                // The ordering is stripped only when it still says what the page rendered
                // - a sort the shopper JUST picked is the submit's whole point and must
                // travel, edited keyword or not.
                form.querySelectorAll('[name="list[fullordering]"]').forEach(function (field) {
                    if (field.value === renderedOrdering) {
                        field.disabled = true;
                        field.setAttribute(STRIPPED, '');
                    }
                });
            }
        };

        form.submit = function () {
            stripEmptyFields();
            nativeSubmit.call(form);
        };

        form.addEventListener('submit', function () {
            stripEmptyFields();
        });
    }

    /**
     * Install the behaviour on every listing form inside a root.
     *
     * @param {Document|Element} [root=document] The subtree to scan. The root itself counts.
     */
    function initFilterForm(root) {
        var scope = root || document;

        if (scope.matches && scope.matches(FORM_SELECTOR)) {
            install(scope);
        }

        if (scope.querySelectorAll) {
            scope.querySelectorAll(FORM_SELECTOR).forEach(install);
        }
    }

    /**
     * What is brought right under the sticky header: the top of the list as the shopper reads it. That is the listing's
     * own form (the search, the sort and the number per page) when it comes before the results region in the page,
     * stands above it in the page's flow (not sticky, not fixed, not beside it) and is close enough that the region's
     * top still lands in view with it (no lower than 40% of the window's height under the header); otherwise the region
     * itself. The form of the same listing: inside the shop's root the region is in (.alfa-app, the class every part of
     * the shop is drawn under; on the component's page its wrapper, which a filters module replaces as a whole).
     *
     * @param {Element} region The results region.
     * @param {number}  header The header's height as measured now (Alfa.headerOffset()).
     *
     * @return {Element} The form or the region.
     */
    function headOf(region, header) {
        var form = (region.closest('.alfa-app') || document).querySelector(FORM_SELECTOR);

        if (!form || form.contains(region) || !(form.compareDocumentPosition(region) & Node.DOCUMENT_POSITION_FOLLOWING)) {
            return region;
        }

        var position = window.getComputedStyle(form).position;
        var box = form.getBoundingClientRect();
        var gap = region.getBoundingClientRect().top - box.top;

        return position !== 'sticky' && position !== 'fixed' && box.height > 0 && gap > 0
            && header + gap <= Math.max(header, window.innerHeight * IN_VIEW)
            ? form
            : region;
    }

    /**
     * Where the page's scroll puts the top of the list (headOf()) right under the sticky header as the header stands
     * now, within the scroll the page has. The header is measured for the region: its scroll-margin-top is the room a
     * template states (--alfa-scroll-offset), and the header never holds the region.
     *
     * @param {Element}   head   What is brought under the header: the listing's form or the region.
     * @param {Element}   region The results region.
     * @param {Element[]} boxes  The elements the header is made of (Alfa.headerBoxes()).
     *
     * @return {number} The scroll position, in pixels.
     */
    function placeOf(head, region, boxes) {
        var page = document.scrollingElement || document.documentElement;
        var place = window.scrollY + head.getBoundingClientRect().top - window.Alfa.headerOffset(region, boxes);

        return Math.max(0, Math.min(page.scrollHeight - page.clientHeight, place));
    }

    /**
     * Slow at the start and at the end, as the browser's own smooth scroll.
     *
     * @param {number} t The share of the movement's time gone, 0 to 1.
     *
     * @return {number} The share of the way gone.
     */
    function ease(t) {
        return t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2;
    }

    /**
     * Move the page in one movement until the top of the list (headOf()) sits right under the sticky header. The place is worked
     * out again on every frame from the header as it stands then, so a header that changes because the page moves is
     * followed while it changes: one that folds a band away on the way down and brings it back on the way up, one a
     * template fixes past a point. The movement then ends under what stays of the header, never with a jump after it.
     * Its time grows with the distance, under a half second, none under prefers-reduced-motion; past it the page keeps
     * following the header frame by frame until the header has held still for a moment (a header folds as it sees the
     * page move, a frame or two late, and slides for a while), a second at the most. It stops at once when the shopper
     * takes over (a wheel, a touch or a key): the place is theirs from then on. Each frame measures only the sticky and
     * fixed elements found before (Alfa.headerBoxes()), which are looked for again every tenth of a second, so a header
     * that a template makes fixed on the way is followed too without walking the page on every frame.
     *
     * @param {Element}   head   What is brought under the header: the listing's form or the region.
     * @param {Element}   region The results region.
     * @param {Element[]} boxes  The elements the header is made of, as found when the movement was decided.
     */
    function glide(head, region, boxes) {
        var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var from = window.scrollY;
        var target = placeOf(head, region, boxes);
        var duration = reduced ? 0 : Math.min(450, Math.max(200, Math.sqrt(Math.abs(target - from)) * 10));
        var started = 0;
        var settled = 0;
        var found = 0;
        var frame = 0;
        var takeovers = ['wheel', 'touchstart', 'keydown'];
        var stop = function () {
            window.cancelAnimationFrame(frame);
            takeovers.forEach(function (name) {
                window.removeEventListener(name, stop, true);
            });
        };
        var step = function (now) {
            if (!started) {
                started = settled = found = now;
            }

            if (now - found >= BOXES_AGAIN) {
                boxes = window.Alfa.headerBoxes(region);
                found = now;
            }

            var progress = duration > 0 ? Math.min(1, (now - started) / duration) : 1;
            var place = placeOf(head, region, boxes);

            // The movement's own time, and every change of the header after it, keep it going.
            if (progress < 1 || Math.abs(place - target) > 0.5) {
                settled = now;
            }

            target = place;

            var y = from + (target - from) * ease(progress);

            if (Math.abs(y - window.scrollY) >= 0.5) {
                window.scrollTo({ top: y, behavior: 'instant' });
            }

            if (now - settled < SETTLE && now - started < duration + FOLLOW_MAX) {
                frame = window.requestAnimationFrame(step);
            } else {
                stop();
            }
        };

        takeovers.forEach(function (name) {
            window.addEventListener(name, stop, { capture: true, passive: true });
        });
        frame = window.requestAnimationFrame(step);
    }

    /**
     * Bring the top of the list (headOf(): the listing's form right above the results, else the results region) under
     * the page's sticky header unless it is in view already, and on a page the server marked focus the region; its
     * name (the pagination's count) is what the focus announces. In view is below the header, and no lower than 40% of
     * the window's height (or than the header's bottom, when the header reaches lower).
     *
     * @param {Element|null} region The results region.
     * @param {boolean}      focus  Whether the region takes the focus: a page load yes, a filters swap no (the shopper
     *                              stays on the control they are on).
     */
    function revealResults(region, focus) {
        if (!region) {
            return;
        }

        if (focus) {
            region.focus({ preventScroll: true });
        }

        var boxes = window.Alfa.headerBoxes(region);
        var header = window.Alfa.headerOffset(region, boxes);
        var head = headOf(region, header);
        var top = head.getBoundingClientRect().top;

        if (top >= header - 1 && top <= Math.max(header, window.innerHeight * IN_VIEW)) {
            return;
        }

        glide(head, region, boxes);
    }

    /**
     * Whether the page was loaded again by a reload or a back or forward move: the shopper's own scroll is restored
     * then, and is kept.
     *
     * @return {boolean}
     */
    function returnedToPage() {
        var entries = window.performance && window.performance.getEntriesByType ? window.performance.getEntriesByType('navigation') : [];
        var type = entries.length > 0 ? entries[0].type : '';

        return type === 'reload' || type === 'back_forward';
    }

    // Back/forward cache restores the DOM as submitted, with the stripped fields still
    // disabled. Re-enable exactly the ones this script disabled, nothing else. Registered
    // once, on the document rather than on a form, so it survives every re-render and
    // cannot stack a second copy of itself per initialisation.
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('[' + STRIPPED + ']').forEach(function (field) {
            field.disabled = false;
            field.removeAttribute(STRIPPED);
        });
    });

    // The replaced subtree is the event's target, so a re-render initialises only what it
    // actually changed. Anything else dispatching joomla:updated simply finds no form.
    document.addEventListener('joomla:updated', function (event) {
        initFilterForm(event.target);
    });

    // A new result set swapped in: the region inside the replaced container, once per swap, brought into view; the
    // focus stays where the shopper is.
    document.addEventListener('alfa:results:updated', function (event) {
        revealResults(event.target && event.target.querySelector ? event.target.querySelector(REGION_SELECTOR) : null, false);
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initFilterForm(document);
        });
    } else {
        initFilterForm(document);
    }

    // A page the server marked is revealed once its layout is final: an image above the region (a subcategory tile)
    // that arrives after the scroll began would leave the region short of the top. Not when the shopper came back to
    // the page by a reload or the back button: the scroll the browser restores is theirs.
    if (!returnedToPage()) {
        if (document.readyState === 'complete') {
            revealResults(document.querySelector(MARKED_SELECTOR), true);
        } else {
            window.addEventListener('load', function () {
                revealResults(document.querySelector(MARKED_SELECTOR), true);
            }, { once: true });
        }
    }
})();

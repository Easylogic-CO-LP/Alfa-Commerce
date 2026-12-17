/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * The height of the page's sticky header, for a script that brings a part of the page under it: the listing's
 * results after a filter or a page change, the cart's picker after its redirect. One measure for every page of the
 * shop, published as Alfa.headerOffset(element), and the elements it measures as Alfa.headerBoxes(element), for a
 * script that measures again on every frame while the page moves.
 */
(function () {
    'use strict';

    window.Alfa = window.Alfa || {};

    /**
     * Whether the template states its header's height (--alfa-scroll-offset): the stylesheets then set the element's
     * scroll-margin-top from it, and nothing is measured.
     *
     * @param {CSSStyleDeclaration} style The element's computed style.
     *
     * @return {boolean}
     */
    function stated(style) {
        return style.getPropertyValue('--alfa-scroll-offset').trim() !== '';
    }

    /**
     * The elements the page's sticky header can be made of: every element outside the given one whose position is
     * sticky or fixed, among those the page draws (nothing under an element of display none is, so its subtree is not
     * walked). Which of them covers the viewport's top is decided at each measure, as the page stands then. None when
     * the template states the header's height.
     *
     * @param {Element} element The element to bring under the header.
     *
     * @return {Element[]} In document order.
     */
    window.Alfa.headerBoxes = function (element) {
        var boxes = [];

        if (stated(window.getComputedStyle(element))) {
            return boxes;
        }

        var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_ELEMENT, {
            acceptNode: function (node) {
                if (node === element) {
                    return NodeFilter.FILTER_REJECT;
                }

                var computed = window.getComputedStyle(node);

                if (computed.display === 'none') {
                    return NodeFilter.FILTER_REJECT;
                }

                return (computed.position === 'sticky' || computed.position === 'fixed') && !node.contains(element)
                    ? NodeFilter.FILTER_ACCEPT
                    : NodeFilter.FILTER_SKIP;
            },
        });

        for (var node = walker.nextNode(); node; node = walker.nextNode()) {
            boxes.push(node);
        }

        return boxes;
    };

    /**
     * The height the page's sticky header covers at the viewport's top, with the room the element keeps under it:
     * the element's scroll-margin-top alone when the template sets --alfa-scroll-offset (the stylesheets set the
     * margin from it); otherwise the header measured now, plus that margin. The measure: among the sticky and fixed
     * boxes (Alfa.headerBoxes()), those that are still sticky or fixed, that reach into the viewport's top 8 px, that
     * are no taller than half the viewport (a cookie wall's backdrop or an open off-canvas menu is a layer, not a
     * header) and that are on screen (visible, and not moved wholly out of the viewport sideways, as a closed side
     * menu often is): the lowest bottom among them. The boxes, not a hit test at the top edge: right after a smooth
     * scroll a hit test there can find nothing but the page itself. A header partly folded away by a transform is
     * measured where it stands, so what is left of it is what counts.
     *
     * @param {Element}   element The element to bring under the header.
     * @param {Element[]} [boxes] The elements to measure, as Alfa.headerBoxes() found them a moment before, for a
     *                            measure repeated on every frame; found now when not given.
     *
     * @return {number} Pixels from the viewport's top.
     */
    window.Alfa.headerOffset = function (element, boxes) {
        var style = window.getComputedStyle(element);
        var margin = parseFloat(style.scrollMarginTop) || 0;

        if (stated(style)) {
            return margin;
        }

        var band = 8;
        var half = window.innerHeight / 2;
        var bottom = 0;

        (boxes || window.Alfa.headerBoxes(element)).forEach(function (node) {
            var box = node.getBoundingClientRect();

            if (box.top > band || box.bottom <= bottom || box.height > half || box.width === 0) {
                return;
            }

            var computed = window.getComputedStyle(node);

            if ((computed.position === 'sticky' || computed.position === 'fixed')
                && computed.visibility !== 'hidden' && computed.visibility !== 'collapse'
                && box.right > 0 && box.left < window.innerWidth) {
                bottom = box.bottom;
            }
        });

        return bottom + margin;
    };
})();

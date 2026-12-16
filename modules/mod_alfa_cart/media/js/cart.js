/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

// Every cart module on the page is wired on its own: its button, its drawer, its re-reads.
document.addEventListener("DOMContentLoaded", () => {
    document.querySelectorAll('[data-mod-cart-outer]').forEach(setUpCart);
});

/**
 * Wire one cart module.
 *
 * @param {HTMLElement} cartOuter The module's root ([data-mod-cart-outer]).
 */
function setUpCart(cartOuter) {
    const cartToggler = cartOuter.querySelector('.cart-toggler');
    const cartItemsWrapper = cartOuter.querySelector('[data-cart-items]').parentElement;

    // Supersede an in-flight update when a newer one starts, so rapid +/- clicks
    // (which each send the absolute new quantity) can't render out of order.
    let quantityUpdateController = new AbortController();

    // The drawer announces alfa:cart:changed under this name and ignores its own
    // announcement; another cart module's, under the same name, it re-reads for.
    const CART_CHANGED_SOURCE = 'cart-module';
    // The instance this drawer is: its AJAX answers are drawn with its own settings.
    const moduleId = encodeURIComponent(cartOuter.dataset.moduleId || '0');
    let announcing = false;

    // A newer re-read supersedes an older one, so the last answer is the one shown.
    let reloadController = new AbortController();

    // "Open the cart": an add claimed through alfaProductAdded opens the drawer
    // once the re-read that alfa:cart:changed started has landed.
    let openAfterSync = false;

    cartToggler.addEventListener("click", toggleCart, false);
    cartItemsWrapper.addEventListener("transitionend", onTransitionCartEnd, false);
    cartItemsWrapper.addEventListener("click", toggleCart, false);

    // Escape closes the drawer with its own movement, not the browser's instant close. Pressed again while it closes,
    // it does not open it anew.
    cartItemsWrapper.addEventListener("cancel", (event) => {
        event.preventDefault();

        if (cartItemsWrapper.classList.contains("cart--visible")) {
            toggleCart();
        }
    });

    // Closed by any way at all (the browser may close it without asking): the drawer
    // and the page are put back in their closed state.
    cartItemsWrapper.addEventListener("close", () => {
        cartItemsWrapper.classList.remove("cart--visible", "cart--animatable");
        document.querySelector("html").classList.remove("mod-alfa-cart-no-scroll");
        cartToggler.setAttribute("aria-expanded", "false");
    });

    cartOuter.addEventListener("click", async (event) => {
        const clickedElement = event.target;

        // Remove line = set its quantity to 0.
        if (clickedElement.matches('[data-action="cart-item-remove"], [data-action="cart-item-remove"] *')) {
            event.preventDefault();
            const row = clickedElement.closest('[data-line-id]');

            if (row) {
                await changeQuantity(parseInt(row.getAttribute('data-line-id'), 10), 0);
            }

            return;
        }

        if (clickedElement.matches('.close-btn, .close-btn *')) {
            toggleCart();
            return;
        }

        // Decrement to the multiple of the step just below the quantity, never
        // below the smallest sale: at the minimum nothing happens, and the
        // remove button deletes the line.
        if (clickedElement.matches('[data-action="cart-item-decrement"], [data-action="cart-item-decrement"] *')) {
            const input = clickedElement.closest('[data-line-id]').querySelector('[data-action="cart-item-quantity"]');
            const { step, min } = stepperFigures(input);
            const quantity = parseInt(input.value, 10);
            const onStep = floorToStep(quantity, step);
            const lower = onStep < quantity ? onStep : onStep - step;

            if (!isNaN(quantity) && lower >= min) {
                input.value = lower;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }

            return;
        }

        // Increment to the multiple of the step just above the quantity, at
        // least the smallest sale, never past the line's maximum.
        if (clickedElement.matches('[data-action="cart-item-increment"], [data-action="cart-item-increment"] *')) {
            const input = clickedElement.closest('[data-line-id]').querySelector('[data-action="cart-item-quantity"]');
            const { step, min, max } = stepperFigures(input);
            const quantity = parseInt(input.value, 10);
            const onStep = floorToStep(quantity, step);
            const higher = Math.max(onStep + step, min);

            if (!isNaN(quantity) && (max === null || higher <= max)) {
                input.value = higher;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
    });

    cartItemsWrapper.addEventListener("change", async (event) => {
        if (!event.target.matches('[data-action="cart-item-quantity"]')) {
            return;
        }

        const row = event.target.closest('[data-line-id]');
        const lineId = parseInt(row.getAttribute('data-line-id'), 10);
        const { step, min, max } = stepperFigures(event.target);
        let quantity = parseInt(event.target.value, 10);

        if (isNaN(quantity) || quantity <= 0) {
            // A cleared or invalid box becomes the smallest sale rather than
            // deleting the line.
            quantity = min;
        } else {
            // Up to a whole multiple of the step, then at least the smallest
            // sale; above the maximum, the largest multiple of the step within
            // it, never below the smallest sale. The server decides in the end.
            const rest = quantity % step;

            if (rest !== 0) {
                quantity += step - rest;
            }

            quantity = Math.max(quantity, min);

            if (max !== null && quantity > max) {
                quantity = Math.max(max - (max % step), min);
            }
        }

        event.target.value = quantity;

        await changeQuantity(lineId, quantity);
    });

    // Another surface changed the cart. An open drawer, or one an add is about to open ("Open the cart"),
    // re-reads its lines and totals; a closed one asks only how much the cart holds, drawn waiting, and reads
    // the rest when it is opened. The drawer's own changes are applied from their answer, so its own signal
    // is ignored.
    document.addEventListener("alfa:cart:changed", (event) => {
        if (announcing && event.detail && event.detail.source === CART_CHANGED_SOURCE) {
            return;
        }

        if (openAfterSync || cartItemsWrapper.classList.contains("cart--visible")) {
            syncCart();
        } else {
            readCart('count');
        }
    });

    // With "Open the cart" the drawer is the add's confirmation: claim the add so
    // the component shows no card, unless the card carries the stock's notice. The
    // re-read itself hangs on alfa:cart:changed.
    document.addEventListener("alfaProductAdded", (event) => {
        if (cartOuter.getAttribute("data-on-add") !== "open") {
            return;
        }

        event.preventDefault();
        openAfterSync = true;
    });

    /**
     * The figures a line's stepper moves by, read from the stepper's own
     * attributes: its whole-unit step (data-step) and smallest sale (min), one
     * unit when absent or invalid, and its maximum (max), none when empty.
     */
    function stepperFigures(input) {
        const step = parseInt(input.dataset.step, 10);
        const min = parseInt(input.min, 10);
        const max = input.max === '' ? NaN : parseInt(input.max, 10);

        return {
            step: step > 0 ? step : 1,
            min: min > 0 ? min : 1,
            max: max >= 0 ? max : null,
        };
    }

    /**
     * A line's quantity less its remainder by the step: the quantity itself
     * when it is a multiple of the step, otherwise the multiple just under it.
     * A line keeps a quantity off the step when the merchant changes the rules
     * after it was stored, so the moves start from here and reach the multiple
     * next to it in either direction, never skipping one.
     */
    function floorToStep(quantity, step) {
        return quantity - (quantity % step);
    }

    /**
     * Set a cart LINE's quantity (0 removes it) and re-render the drawer. The cart
     * is line-based: distinct configurations of the same product are distinct
     * lines, so every operation keys on the line id, never the item id.
     */
    async function changeQuantity(lineId, quantity) {
        if (!lineId || lineId <= 0 || quantity < 0) {
            console.error('mod_alfa_cart: invalid line id or quantity');
            return;
        }

        quantityUpdateController.abort();
        quantityUpdateController = new AbortController();

        const params = new URLSearchParams();
        params.append('id_line', lineId);
        params.append('quantity', quantity);

        const basePath = Joomla.getOptions('system.paths').base || '';
        const url = basePath + '/index.php?option=com_ajax&module=alfa_cart&method=setQuantity&format=json&module_id=' + moduleId;

        try {
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': Joomla.getOptions('csrf.token', ''),
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: params,
                signal: quantityUpdateController.signal,
            });

            if (!response.ok) {
                console.error('mod_alfa_cart: update request failed', response.statusText);
                return;
            }

            const data = await response.json();

            // A refused change is answered with the drawer as it stands: the
            // line at the quantity the cart kept, and the cart's words inside it.
            if (!data.success) {
                if (data.data && data.data.tmpl) {
                    applyCartResponse(data.data);
                }

                return;
            }

            applyCartResponse(data.data);

            // The contents changed here; the other cart surfaces re-read theirs. A
            // remove is the quantity 0 write, read from what was posted.
            announcing = true;
            document.dispatchEvent(new CustomEvent('alfa:cart:changed', {
                bubbles: true,
                detail: { source: CART_CHANGED_SOURCE, action: Number(params.get('quantity')) === 0 ? 'remove' : 'quantity' },
            }));
            announcing = false;
        } catch (error) {
            if (error.name !== 'AbortError') {
                console.error('mod_alfa_cart: update error', error);
            }
        }
    }

    /**
     * Re-fetch and re-render the drawer without mutating the cart. A look: it never
     * announces alfa:cart:changed. A newer re-read supersedes this one.
     *
     * @param {string} method 'reload': the lines and totals, for a drawer the visitor sees; 'count': how
     *                        much the cart holds, the drawer drawn waiting for its lines.
     *
     * @return {Promise<string>} 'applied', 'aborted' (a newer re-read took over) or 'failed'.
     */
    async function readCart(method) {
        reloadController.abort();
        reloadController = new AbortController();

        const basePath = Joomla.getOptions('system.paths').base || '';
        const url = basePath + '/index.php?option=com_ajax&module=alfa_cart&method=' + method + '&format=json&module_id=' + moduleId;

        try {
            const response = await fetch(url, { signal: reloadController.signal });

            if (!response.ok) {
                throw new Error(response.statusText);
            }

            const data = await response.json();

            if (!data.success) {
                return 'failed';
            }

            applyCartResponse(data.data);

            return 'applied';
        } catch (error) {
            if (error.name === 'AbortError') {
                return 'aborted';
            }

            console.error('mod_alfa_cart: reload error', error);

            return 'failed';
        }
    }

    /** Re-read the drawer; open it when an add claimed by "Open the cart" is waiting. */
    async function syncCart() {
        const outcome = await readCart('reload');

        // A superseded re-read decides nothing: the newer one opens the drawer.
        if (outcome === 'aborted') {
            return;
        }

        // The claimed add showed no card, so the drawer is its only confirmation: it
        // opens whatever the re-read's outcome, as the "Open the cart" option promises.
        if (openAfterSync) {
            openAfterSync = false;
            openCart();
        }
    }

    /** Swap in the re-rendered drawer markup and refresh the toggler counter. */
    function applyCartResponse(payload) {
        // The drawer in place with the keyboard's focus kept, and what the cart said about the change read out.
        const drawn = Alfa.cartRedraw(cartOuter.querySelector('[data-cart-items]'), payload.tmpl);
        const said = drawn ? drawn.querySelector('[data-cart-messages]') : null;

        if (said && said.textContent.trim() !== '') {
            Alfa.cartSay(said.textContent);
        }

        // What the counter counts, as the module's layout printed it on the toggler. A
        // layout that names no mode (an older override) keeps the counter it
        // printed: the script never guesses what the counter counts.
        const mode = cartToggler.getAttribute('data-counter-mode');

        if (mode === 'items' || mode === 'quantity') {
            const counter = mode === 'items' ? payload.total_items : payload.total_quantity;
            const counted = cartToggler.getAttribute('data-label-counted');

            cartToggler.setAttribute('data-counter', counter);

            // The button's name says the figure its counter shows.
            if (counted) {
                cartToggler.setAttribute('aria-label', counted.replace('%d', String(counter)));
            }
        }
    }

    /** Open the drawer if it is not already visible. */
    function openCart() {
        // One drawer at a time: with another cart module's drawer open, this one stays shut.
        if (!cartItemsWrapper.classList.contains("cart--visible") && !document.querySelector(".mod-alfa-cart-data[open]")) {
            toggleCart();
        }
    }

    function toggleCart(event = null) {
        if (event && event.target.closest("[data-cart-items]")) {
            return;
        }

        if (!cartItemsWrapper.classList.contains("cart--visible")) {
            // The page drew the drawer from how much the cart holds: its lines and totals are read now,
            // by the drawer's own request, and drawn in the open drawer when they arrive.
            if (cartOuter.querySelector('[data-cart-items]').hasAttribute('data-cart-pending')) {
                readCart('reload');
            }

            // Opened as a modal first and laid out closed there, so the opening is a
            // transition from the closed look rather than a jump to the open one.
            if (!cartItemsWrapper.open) {
                cartItemsWrapper.showModal();
                cartItemsWrapper.getBoundingClientRect();
            }

            cartItemsWrapper.classList.add("cart--animatable");
            document.querySelector("html").classList.add("mod-alfa-cart-no-scroll");
            cartItemsWrapper.classList.add("cart--visible");
            cartToggler.setAttribute("aria-expanded", "true");
        } else {
            cartItemsWrapper.classList.add("cart--animatable");
            document.querySelector("html").classList.remove("mod-alfa-cart-no-scroll");
            cartItemsWrapper.classList.remove("cart--visible");
            closeWhenStill();
        }
    }

    /**
     * Close the dialog once the drawer's closing transitions have ended, at once when
     * it has none; the focus then returns to what opened it. Reopened meanwhile, it stays.
     */
    async function closeWhenStill() {
        const closing = cartItemsWrapper.getAnimations({ subtree: true })
            .filter((animation) => animation instanceof CSSTransition)
            .map((animation) => animation.finished);

        await Promise.allSettled(closing);

        if (!cartItemsWrapper.classList.contains("cart--visible") && cartItemsWrapper.open) {
            cartItemsWrapper.close();
        }
    }

    function onTransitionCartEnd() {
        cartItemsWrapper.classList.remove("cart--animatable");
    }
}

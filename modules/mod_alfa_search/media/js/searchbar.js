/**
 * Alfa Search Module
 * Professional search implementation with class structure
 *
 * @package     Alfa.Module
 * @subpackage  mod_alfa_search
 * @author      Agamemnon Fakas <info@easylogic.gr>
 * @copyright   (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE
 * @since  1.0.0
 */

(function() {
    'use strict';

    /**
     * Search Module Class
     */
    class AlfaSearchModule {
        /**
         * One search box: the module's root (.alfasearch-wrapper), so two search modules on a page each drive
         * their own box and popup.
         *
         * @param {HTMLElement} root The module's root
         * @param {boolean} shortcut Whether this box answers the "/" key (the page's first box only)
         */
        constructor(root, shortcut) {
            this.root = root;
            this.shortcut = shortcut;

            // Configuration
            this.config = {
                typingDelay: 300,
                focusOutDelay: 150,
                maxHeightOffset: 20
            };

            // DOM elements
            this.elements = {
                searchInput: null,
                searchPopup: null,
                searchLoading: null,
                searchStatus: null,
                form: null
            };

            // State
            this.state = {
                typingTimer: null,
                abortController: null,
                isPopupFocused: false,
                minChars: 2,
                ajaxUrl: ''
            };
        }

        /**
         * Initialize the module
         *
         * @returns {boolean} Success status
         */
        init() {
            try {
                // Get DOM elements
                if (!this.getDOMElements()) {
                    this.logError('Required DOM elements not found');
                    return false;
                }

                // Get configuration from form attributes
                this.getConfiguration();

                // Set up event listeners
                this.setupEventListeners();

                return true;

            } catch (error) {
                this.logError('Initialization failed', error);
                return false;
            }
        }

        /**
         * Get required DOM elements
         *
         * @returns {boolean} Success status
         */
        getDOMElements() {
            this.elements.searchInput = this.root.querySelector('.searchbar');
            this.elements.searchPopup = this.root.querySelector('.searchbar-popup');
            this.elements.searchLoading = this.root.querySelector('.loading-img');
            this.elements.searchStatus = this.root.querySelector('[data-search-status]');

            if (!this.elements.searchInput || !this.elements.searchPopup) {
                return false;
            }

            this.elements.form = this.elements.searchInput.closest('form');
            return !!this.elements.form;
        }

        /**
         * Get configuration from form attributes
         */
        getConfiguration() {
            this.state.minChars = parseInt(
                this.elements.form.getAttribute('data-minchars') || '2',
                10
            );
            // Trimmed, so a whitespace-only attribute is treated as the absence it is. An absent
            // attribute already arrives as null from getAttribute.
            this.state.ajaxUrl = (this.elements.form.getAttribute('data-action') || '').trim();

            if (!this.state.ajaxUrl) {
                // Said once per page load rather than once per keystroke: this is a broken
                // configuration, not a runtime condition, and the merchant needs to see it.
                this.logError('No search endpoint declared (data-action); search is disabled.');
            }
        }

        /**
         * Set up all event listeners
         */
        setupEventListeners() {
            // Focus events
            this.elements.searchInput.addEventListener('focus', () => this.handleFocusIn());
            this.elements.form.addEventListener('focusout', () => this.handleFocusOut());
            this.elements.searchPopup.addEventListener('focusout', () => this.handleFocusOut());

            // Input event
            this.elements.searchInput.addEventListener('input', () => this.handleInput());

            // Suggestion chips (delegated: the popup HTML is replaced each search).
            // Picking a suggestion is the USER converting greeklish to the real word:
            // put it in the box and run the REAL search with the REAL query, never a
            // machine rewrite.
            this.elements.searchPopup.addEventListener('click', (e) => this.handleSuggestionClick(e));

            // Click outside to close
            document.addEventListener('click', (e) => this.handleOutsideClick(e));

            // Keyboard shortcuts
            document.addEventListener('keydown', (e) => this.handleKeyboard(e));
            this.root.addEventListener('keydown', (e) => this.handleEscape(e));
        }

        /**
         * Handle focus in event
         */
        handleFocusIn() {
            this.elements.searchPopup.style.maxHeight = this.calculateMaxHeight() + 'px';
            this.state.isPopupFocused = true;

            // Show popup if it has content
            if (this.elements.searchPopup.innerHTML.trim()) {
                this.elements.searchPopup.classList.add('active');
            }
        }

        /**
         * Handle focus out event
         */
        handleFocusOut() {
            setTimeout(() => {
                if (!this.state.isPopupFocused) {
                    this.elements.searchPopup.classList.remove('active');
                }
            }, this.config.focusOutDelay);
        }

        /**
         * Handle outside click
         *
         * @param {Event} event Click event
         */
        handleOutsideClick(event) {
            const isInsideSearch = this.elements.searchInput.contains(event.target)
                || this.elements.searchPopup.contains(event.target);

            if (!isInsideSearch) {
                this.state.isPopupFocused = false;
                this.elements.searchPopup.classList.remove('active');
            }
        }

        /**
         * Handle input event with debouncing
         */
        handleInput() {
            clearTimeout(this.state.typingTimer);

            const query = this.elements.searchInput.value.trim();

            // Clear results if query too short
            if (query.length < this.state.minChars) {
                this.clearResults();
                return;
            }

            // Validate max length
            if (query.length > 100) {
                this.showError(this.elements.form.getAttribute('data-too-long') || '');
                return;
            }

            // Debounce - wait for user to stop typing
            this.state.typingTimer = setTimeout(() => {
                this.performSearch(query);
            }, this.config.typingDelay);
        }

        /**
         * Handle a click on a suggestion chip.
         *
         * @param {Event} event Click event
         */
        handleSuggestionClick(event) {
            const chip = event.target.closest('.search-suggestion');

            if (!chip) {
                return;
            }

            event.preventDefault();

            const term = chip.getAttribute('data-suggestion') || chip.textContent.trim();

            if (!term) {
                return;
            }

            // Cancel the debounce so the chosen word is not overtaken by a stale
            // keystroke, put it in the box, and run the real search immediately.
            clearTimeout(this.state.typingTimer);
            this.elements.searchInput.value = term;
            this.elements.searchInput.focus();
            this.performSearch(term);
        }

        /**
         * Handle keyboard shortcuts
         *
         * @param {KeyboardEvent} event Keyboard event
         */
        handleKeyboard(event) {
            // "/" key to focus search: the page's first box only, so two boxes do not both take it
            if (this.shortcut && event.key === '/' && !event.ctrlKey && !event.altKey && !event.metaKey) {
                const activeElement = document.activeElement;

                // Don't trigger if already in an input
                if (activeElement.tagName === 'INPUT' || activeElement.tagName === 'TEXTAREA') {
                    return;
                }

                event.preventDefault();
                this.elements.searchInput.focus();
            }
        }

        /**
         * "Escape", pressed anywhere in the module, closes the open results and goes no further: a window of the
         * page's that holds the box, a native one or a script's, stays. With none open the key is the page's.
         *
         * @param {KeyboardEvent} event Keyboard event
         */
        handleEscape(event) {
            if (event.key !== 'Escape' || !this.isOpen()) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            this.closeSearch();
        }

        /**
         * Perform search request
         *
         * @param {string} query Search query
         */
        async performSearch(query) {
            // FAIL CLOSED WITHOUT AN ENDPOINT. data-action is the only address this module has,
            // and only PHP can build it: Route::_ is what knows the site's SEF and language
            // routing. It can legitimately come back empty: an absent attribute, or a Route::_
            // that returned null (Route::link swallows a component-router RuntimeException and
            // answers null), which PHP prints as nothing.
            //
            // Without this the empty string went straight to fetch(), where it is a RELATIVE url
            // and therefore resolves to the CURRENT DOCUMENT, so every search POSTed its query
            // at the page the shopper was standing on. That page answers 200 with HTML, the JSON
            // parse throws, and the shopper is shown "Network error" while the server has
            // rendered a whole page per keystroke burst.
            //
            // Returning here and nothing else is deliberate: no fallback to the current page, no
            // guessed endpoint. The box stays a plain input and the form's own submit still
            // searches, which is what it does with JavaScript off.
            if (!this.state.ajaxUrl) {
                return;
            }

            // Cancel previous request
            if (this.state.abortController) {
                this.state.abortController.abort();
            }
            this.state.abortController = new AbortController();

            // Show loading indicator
            this.showLoading();

            try {
                // Prepare request
                const params = new URLSearchParams();
                params.append('query', query);

                // Make request
                const response = await fetch(this.state.ajaxUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: params,
                    signal: this.state.abortController.signal
                });

                // A failure is said in the layout's words; a refusal (400, 404) is read like any answer, and says why
                // in its own sentence.
                if (response.status >= 500) {
                    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                }

                // Parse JSON response
                const data = await response.json();

                // Handle response
                if (data.error || data.success === false) {
                    this.showError(data.message || this.elements.form.getAttribute('data-error') || '');
                } else {
                    this.displayResults(data.data);
                    this.say(data.message || '');
                }

            } catch (error) {
                if (error.name !== 'AbortError') {
                    this.logError('Search request failed', error);
                    this.showError(this.elements.form.getAttribute('data-error') || '');
                }
            } finally {
                this.hideLoading();
            }
        }

        /**
         * Display search results
         *
         * @param {Object} data Response data
         */
        displayResults(data) {
            if (!data || !data.html) {
                this.clearResults();
                return;
            }

            this.elements.searchPopup.innerHTML = data.html;
            this.elements.searchPopup.classList.add('active');

        }

        /**
         * Show error message
         *
         * @param {string} message Error message
         */
        showError(message) {
            const errorHtml = `
                <div class="search-error">
                    <span class="search-error-icon" aria-hidden="true">⚠</span>
                    <span class="search-error-text">${this.escapeHtml(message)}</span>
                </div>
            `;

            this.elements.searchPopup.innerHTML = errorHtml;
            this.elements.searchPopup.classList.add('active');
            this.say(message);
        }

        /**
         * Clear search results
         */
        clearResults() {
            this.elements.searchPopup.innerHTML = '';
            this.elements.searchPopup.classList.remove('active');
        }

        /**
         * Show loading indicator
         */
        showLoading() {
            if (this.elements.searchLoading) {
                this.elements.searchLoading.classList.add('show');
            }
        }

        /**
         * Hide loading indicator
         */
        hideLoading() {
            if (this.elements.searchLoading) {
                this.elements.searchLoading.classList.remove('show');
            }
        }

        /**
         * Close search popup
         */
        closeSearch() {
            // The focus stays in the search box, or comes back to it from the results, rather than leaving the page.
            if (this.elements.searchPopup.contains(document.activeElement)) {
                this.elements.searchInput.focus();
            }

            this.elements.searchPopup.classList.remove('active');
            this.state.isPopupFocused = false;
        }

        /**
         * Say what a search found on the module's status line, which a screen reader reads.
         *
         * @param {string} words The words; empty clears the line.
         */
        say(words) {
            if (this.elements.searchStatus) {
                this.elements.searchStatus.textContent = words;
            }
        }

        /**
         * Whether the results are open.
         *
         * @returns {boolean} True while they are shown
         */
        isOpen() {
            return this.elements.searchPopup.classList.contains('active');
        }

        /**
         * Calculate maximum height for popup
         *
         * @returns {number} Maximum height in pixels
         */
        calculateMaxHeight() {
            try {
                const maxAvailableHeight = Math.min(
                    window.innerHeight,
                    document.body.scrollHeight
                );

                const inputRect = this.elements.searchInput.getBoundingClientRect();
                const inputTop = inputRect.top + window.scrollY;

                return maxAvailableHeight
                    - inputTop
                    - this.elements.searchInput.offsetHeight
                    - this.config.maxHeightOffset;

            } catch (error) {
                this.logError('Error calculating max height', error);
                return 400; // Fallback value
            }
        }

        /**
         * Escape HTML to prevent XSS
         *
         * @param {string} text Text to escape
         * @returns {string} Escaped text
         */
        escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        /**
         * Log message (for debugging)
         *
         * @param {string} message Log message
         * @param {Object} data Additional data
         */
        log(message, data = null) {
            if (console && console.log) {
                const logMessage = '[AlfaSearch] ' + message;
                data ? console.log(logMessage, data) : console.log(logMessage);
            }
        }

        /**
         * Log error
         *
         * @param {string} message Error message
         * @param {Error|Object} error Error object
         */
        logError(message, error = null) {
            if (console && console.error) {
                const errorMessage = '[AlfaSearch ERROR] ' + message;
                error ? console.error(errorMessage, error) : console.error(errorMessage);
            }
        }
    }

    /**
     * Initialize module when DOM is ready
     */
    function initialize() {
        document.querySelectorAll('.alfasearch-wrapper').forEach((root, index) => {
            const searchModule = new AlfaSearchModule(root, index === 0);

            if (searchModule.init() && index === 0) {
                // The page's first box, exposed for debugging (optional)
                window.alfaSearch = searchModule;
            }
        });
    }

    // Initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize);
    } else {
        initialize();
    }

})();

/**
 * @package     Alfa.Administrator
 * @subpackage  com_alfa
 * @author      Agamemnon Fakas <info@easylogic.gr>
 * @copyright   (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE
 * @version     1.0.2
 *
 * Media Manager: handles drag-and-drop uploads, media picker integration,
 * URL insertion, sortable grid, thumbnails, and delete actions.
 * One manager per media zone ([data-media-zone]); every element it reads
 * is looked up inside its own zone, so two zones on a page never meet.
 */

(function () {
    'use strict';


    const MediaManager = {

        config: {
            // Containers
            gridSelector:               '[data-media-grid]',
            dropzoneSelector:           '.media-dropzone-inner',
            dropzoneOverlaySelector:    '.media-dropzone-overlay',
            formSelector:               '.adminForm',

            // Media card
            cardSelector:               '.media-card',
            deleteButtonSelector:       '.media-btn-delete',
            deleteFlagSelector:         '.media-delete-flag',
            sourceInputSelector:        '.media-source-input',
            typeInputSelector:          'input[name$="[type]"]',
            cardErrorContainerSelector:    '.errors-container',

            // Thumbnail
            thumbnailInputSelector:     '.media-thumbnail-input',
            thumbnailImageSelector:     '.media-thumbnail-img',
            thumbnailButtonSelector:    '.media-thumbnail-btn',
            thumbnailPickerInputSelector: '.media-thumbnail-picker-input',
            thumbnailOpenBtnSelector:   '[data-media-thumbnail-open]',

            // Media picker (library)
            pickerInputSelector:        '[data-media-picker-input]',
            pickerOpenBtnSelector:      '[data-media-picker-open]',

            // File input (drag & drop)
            fileInputSelector:          '[data-media-file-input]',

            // Toolbar
            mediaOptionsDropdownButton: '.button-media-actions',
            selectLibraryBtnSelector:   '.media-action-select-media',

            // URL modal
            urlModalSelector:           '[id$="-url-modal"]',
            urlInputSelector:           '[data-media-url-input]',
            urlErrorSelector:           '[data-media-url-error]',
            urlSubmitSelector:          '[data-media-url-submit]',
            urlThumbnailBtnSelector:    '.media-url-thumbnail-btn',

            // Placeholder
            placeholderSelector:        '.media-placeholder',
            emptyTemplateSelector:      '[data-media-empty]',

            // AJAX
            ajaxEndpoint: 'index.php?option=com_alfa&task=media.getSource&format=json',

            // Validation
            maxFileSize: 5 * 1024 * 1024,
            allowedMimes: Joomla.getOptions('com_alfa.mimes'),

            // Allow Multiple Media
            allowMultiple: Joomla.getOptions('com_alfa.multiple'),

            // Allowed Types
            allowedTypes: Joomla.getOptions('com_alfa.types'),

            // Sortable
            sortableOptions: {
                draggable:  '.media-card',
                handle:     '.drag-handle',
                animation:  150,
                ghostClass:  'sortable-ghost',
                chosenClass: 'sortable-chosen',
                dragClass:   'sortable-drag',
            },

            // Deleted Card CSS class
            deletedCardClass: 'is-deleted',

            // Messages
            messages: {
                deleteConfirm:          'COM_ALFA_MEDIA_DELETE_CONFIRM',
                deleteLinkConfirm:      'COM_ALFA_MEDIA_DELETE_LINK_CONFIRM',
                noValidFiles:           'COM_ALFA_MEDIA_NO_VALID_FILES',
                someInvalid:            'COM_ALFA_MEDIA_SOME_INVALID',
                limitReached:           'COM_ALFA_MEDIA_LIMIT_REACHED_ERROR',
                loadPreviewError:       'COM_ALFA_MEDIA_LOAD_PREVIEW_ERROR',
                thumbnailErrorAlert:    'COM_ALFA_MEDIA_THUMBNAIL_ERROR_ALERT'
            },
        },

        fileMap: null,
        sortableInstance: null,
        basePath: '',
        root: null,

        //  Init

        /**
         * A manager for one zone: its own state, the shared behaviour.
         *
         * @param {HTMLElement} root The zone ([data-media-zone]).
         * @returns {object} The zone's manager.
         */
        create(root) {
            const manager = Object.create(this);

            manager.root = root;
            manager.fileMap = new Map();
            manager.sortableInstance = null;
            manager.config = this.deepMerge(this.config, {});

            return manager;
        },

        init() {
            if (window.MediaManagerConfig) {
                this.config = this.deepMerge(this.config, window.MediaManagerConfig);
            }

            // The zone's own settings, as its field rendered them; the page options otherwise.
            if (this.root.dataset.multiple !== undefined) {
                this.config.allowMultiple = this.root.dataset.multiple === '1';
            }

            if (this.root.dataset.types) {
                try {
                    this.config.allowedTypes = JSON.parse(this.root.dataset.types);
                } catch (e) {
                    // Keep the page option.
                }
            }

            // The config object literal reads Joomla.getOptions at script-parse time,
            // which can run before the joomla-script-options JSON is in the DOM (=> null).
            // Re-read here, on init (DOM ready), so the values are always populated.
            this.config.allowedMimes = Joomla.getOptions('com_alfa.mimes', this.config.allowedMimes);

            // Align the client size cap to the upload limit the save applies: Joomla's Media
            // limit within PHP's (MediaLimits::upload()). Falls back to the literal default.
            const serverMaxUpload = Joomla.getOptions('com_alfa.maxUploadSize', 0);
            if (serverMaxUpload > 0) {
                this.config.maxFileSize = serverMaxUpload;
            }

            this.basePath = Joomla.getOptions('system.paths').base || '';

            const allowedTypes = this.config.allowedTypes;

            if (allowedTypes.includes('media')) {
                this.setupDropArea();
            } else {
                const dropzone = this.root.querySelector(this.config.dropzoneSelector);
                if (dropzone) {
                    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(evt => {
                        dropzone.addEventListener(evt, (e) => {
                            e.preventDefault();
                            e.stopPropagation();

                            if (evt === 'drop') {
                                this.showError(this.getText('COM_ALFA_MEDIA_TYPE_NOT_ALLOWED', 'This media type is not allowed.'));
                            }
                        }, false);
                    });
                }
            }

            this.setupMediaPicker();
            this.setupSortable();
            this.setupDeleteHandlers();
            this.setupUrlModal();
            this.setupThumbnailPicker();
            this.blockSaveButton();
            this.mediaErrorHandler();

            this.updateFileInputOrder();

        },

        //  Utilities

        deepMerge(target, source) {
            const output = Object.assign({}, target);
            if (this.isObject(target) && this.isObject(source)) {
                Object.keys(source).forEach(key => {
                    if (this.isObject(source[key])) {
                        if (!(key in target)) {
                            Object.assign(output, { [key]: source[key] });
                        } else {
                            output[key] = this.deepMerge(target[key], source[key]);
                        }
                    } else {
                        Object.assign(output, { [key]: source[key] });
                    }
                });
            }
            return output;
        },

        isObject(item) {
            return item && typeof item === 'object' && !Array.isArray(item);
        },

        getText(key, defaultText) {
            if (typeof Joomla !== 'undefined' && Joomla.Text) {
                return Joomla.Text._(key, defaultText);
            }
            return defaultText;
        },

        formatBytes(bytes) {
            if (!bytes) return '0 B';
            const units = ['B', 'KB', 'MB', 'GB'];
            const i = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
            return (bytes / Math.pow(1024, i)).toFixed(i ? 1 : 0) + ' ' + units[i];
        },

        showError(message) {
            if (typeof Joomla !== 'undefined' && Joomla.renderMessages) {
                Joomla.renderMessages({ error: [message] });
            } else {
                Alfa.alert(message);
            }
        },

        showWarning(message) {
            if (typeof Joomla !== 'undefined' && Joomla.renderMessages) {
                Joomla.renderMessages({ warning: [message] });
            } else {
                console.warn(message);
            }
        },

        //  Drop area

        setupDropArea() {
            const dropzone = this.root.querySelector(this.config.dropzoneSelector);
            const overlay  = this.root.querySelector(this.config.dropzoneOverlaySelector);

            if (!dropzone || !overlay) return;

            const preventDefaults = (e) => {
                e.preventDefault();
                e.stopPropagation();
            };

            ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(evt => {
                dropzone.addEventListener(evt, preventDefaults, false);
            });

            const handleDragEnter = (e) => {
                const types = e.dataTransfer?.types ? Array.from(e.dataTransfer.types) : [];
                if (types.includes('Files')) overlay.classList.add('hovered');
            };

            const handleDragLeave = (e) => {
                if (e.target === dropzone || !dropzone.contains(e.relatedTarget)) {
                    overlay.classList.remove('hovered');
                }
            };

            ['dragenter', 'dragover'].forEach(evt => dropzone.addEventListener(evt, handleDragEnter));
            ['dragleave', 'drop'].forEach(evt => dropzone.addEventListener(evt, handleDragLeave));

            dropzone.addEventListener('drop', (e) => {
                overlay.classList.remove('hovered');

                this.handleDrop(e);
            });
        },

        handleDrop(e) {
            const files = Array.from(e.dataTransfer.files);
            if (files.length === 0) return;

            const availableSlots = this.checkMediaSlotAvailability();
            if (availableSlots === 0) return;

            // validateFile shows a specific reason (type / size) for each rejected file.
            let validFiles = files.filter(file => this.validateFile(file));

            if (validFiles.length === 0) {
                return;
            }

            if (validFiles.length > availableSlots) {
                validFiles = validFiles.slice(0, availableSlots);
                this.showWarning(this.getText(this.config.messages.limitReached) + `${availableSlots}`);
            } else if (validFiles.length < files.length) {
                this.showWarning(this.getText(this.config.messages.someInvalid, 'Some files were skipped'));
            }

            validFiles.forEach(file => this.addDroppedFile(file));
        },

        validateFile(file) {
            const mimes = this.config.allowedMimes;
            // Tolerate array (normal), CSV string, or object (defensive).
            const mimeList = Array.isArray(mimes) ? mimes
                           : (typeof mimes === 'string' && mimes.length ? mimes.split(',')
                           : (mimes && typeof mimes === 'object' ? Object.values(mimes) : []));

            if (!mimeList.includes(file.type)) {
                this.showError(
                    this.getText('COM_ALFA_MEDIA_MIME_NOT_SUPPORTED', 'The file type "%s" is not supported.')
                        .replace('%s', file.type || file.name),
                );
                return false;
            }

            if (file.size > this.config.maxFileSize) {
                this.showError(
                    this.getText('COM_ALFA_MEDIA_FILE_TOO_LARGE', 'The file "%s" is too large (%s). The maximum upload size is %s.')
                        .replace('%s', file.name)
                        .replace('%s', this.formatBytes(file.size))
                        .replace('%s', this.formatBytes(this.config.maxFileSize)),
                );
                return false;
            }

            return true;
        },

        addDroppedFile(file) {
            const blobUrl = URL.createObjectURL(file);
            this.fileMap.set(blobUrl, file);
            this.fetchMediaPreview(blobUrl, blobUrl, 'drop');
        },

        //  MEDIA PICKER (library)

        setupMediaPicker() {
            const toolbarBtn = this.root.querySelector(this.config.selectLibraryBtnSelector);
            const hiddenBtn  = this.root.querySelector(this.config.pickerOpenBtnSelector);
            const pickerInput = this.root.querySelector(this.config.pickerInputSelector);

            if (!toolbarBtn || !hiddenBtn || !pickerInput) return;

            toolbarBtn.addEventListener('click', () => {
                const availableSlots = this.checkMediaSlotAvailability();

                if (availableSlots === 0) {
                    toolbarBtn.disabled = true;
                    return;
                }

                hiddenBtn.click();
                pickerInput.addEventListener('change', () => {
                    const selectedPath = pickerInput.value;
                    if (selectedPath) {
                        this.addMediaFromPicker(selectedPath);
                        pickerInput.value = '';
                    }
                }, {once: true});
            });
        },

        addMediaFromPicker(path) {
            this.fetchMediaPreview(path, path, 'picker');
        },

        //  Sortable

        setupSortable() {
            const container = this.root.querySelector(this.config.gridSelector);
            if (!container) return;

            this.updatePlaceholder();

            this.sortableInstance = new Sortable(container, {
                ...this.config.sortableOptions,
                onEnd: (evt) => {
                    this.updateFileInputOrder();

                },
            });
        },

        //  Delete

        setupDeleteHandlers() {
            const container = this.root.querySelector(this.config.gridSelector);
            if (!container) return;

            container.addEventListener('click', (e) => {
                if (!e.target.closest(this.config.deleteButtonSelector)) return;

                const card = e.target.closest(this.config.cardSelector);
                if (!card) return;

                const isNew   = card.dataset.isNew === '1';
                const message = card.querySelector(this.config.typeInputSelector)?.value === 'url'
                    ? this.getText(this.config.messages.deleteLinkConfirm, 'Delete this link?')
                    : this.getText(this.config.messages.deleteConfirm, 'Delete this image?');

                // Asked first in the administrator's own popup; the image or the link goes on yes.
                Alfa.confirm(message, { confirm: this.getText('JACTION_DELETE', 'Delete'), icon: 'icon-trash' }).then((yes) => {
                    if (yes) {
                        this.removeCard(card, isNew);
                    }
                });
            });
        },

        removeCard(card, isNew) {
            if (isNew) {
                const sourceInput = card.querySelector(this.config.sourceInputSelector);
                if (sourceInput && sourceInput.value.startsWith('blob:')) {
                    this.fileMap.delete(sourceInput.value);
                }
                card.remove();
                this.updateFileInputOrder();
            } else {
                const deleteFlag = card.querySelector(this.config.deleteFlagSelector);
                if (deleteFlag) {
                    deleteFlag.checked = true;
                    card.classList.add(this.config.deletedCardClass);
                }
            }

            this.updatePlaceholder();
        },

        //  Thumbnail picker

        setupThumbnailPicker() {
            const sharedInput = this.root.querySelector(this.config.thumbnailPickerInputSelector);
            const hiddenBtn   = this.root.querySelector(this.config.thumbnailOpenBtnSelector);
            const container   = this.root.querySelector(this.config.gridSelector);

            if (!sharedInput || !hiddenBtn || !container) return;

            let selectedCard = null;

            container.addEventListener('click', (e) => {
                const btn = e.target.closest(this.config.thumbnailButtonSelector);
                if (!btn) return;

                e.preventDefault();
                selectedCard = btn.closest(this.config.cardSelector);
                hiddenBtn.click();
            });

            sharedInput.addEventListener('change', () => {
                if (!selectedCard) return;

                const newValue = sharedInput.value;

                const safeUrlValue = encodeURI(newValue);
                const img   = selectedCard.querySelector(this.config.thumbnailImageSelector);
                const input = selectedCard.querySelector(this.config.thumbnailInputSelector);

                if (img) {
                    img.src = this.siteRoot() + safeUrlValue;
                    img.style.display = '';

                    this.mediaErrorHandler();
                }

                if (input) input.value = newValue;

                sharedInput.value = '';
                selectedCard = null;
            });
        },

        // The site's root URL (Joomla's system.paths), so a picked path previews on a Joomla in a subfolder too.
        siteRoot() {
            const paths = window.Joomla && Joomla.getOptions ? Joomla.getOptions('system.paths') : null;

            return paths && paths.rootFull ? paths.rootFull : '/';
        },

        //  URL modal

        setupUrlModal() {
            const modalEl      = this.root.querySelector(this.config.urlModalSelector);
            const urlInput     = this.root.querySelector(this.config.urlInputSelector);
            const urlError     = this.root.querySelector(this.config.urlErrorSelector);
            const urlSubmit    = this.root.querySelector(this.config.urlSubmitSelector);
            const thumbBtn     = this.root.querySelector(this.config.urlThumbnailBtnSelector);
            const pickerInput  = this.root.querySelector(this.config.pickerInputSelector);
            const pickerOpenBtn = this.root.querySelector(this.config.pickerOpenBtnSelector);

            if (!modalEl || !urlSubmit) return;

            const modal = bootstrap.Modal.getInstance(modalEl);

            // Thumbnail preview inside URL modal
            const thumbPreview = document.createElement('img');
            thumbPreview.className = 'media-url-thumb-preview';

            if (thumbBtn && pickerInput && pickerOpenBtn) {
                thumbBtn.addEventListener('click', () => pickerOpenBtn.click());

                pickerInput.addEventListener('change', () => {
                    const safePath = encodeURI(pickerInput.value);

                    thumbPreview.src = this.siteRoot() + safePath;
                    thumbBtn.insertAdjacentElement('afterend', thumbPreview);
                });
            }

            // What the popup is told, under the address: never on the page behind the popup.
            const sayUnder = (message) => {
                urlError.innerText = message;
                urlError.classList.add('visible');
            };

            urlSubmit.addEventListener('click', (e) => {
                e.preventDefault();

                const availableSlots = this.checkMediaSlotAvailability(sayUnder);

                if (availableSlots === 0) {
                    urlSubmit.disabled = true;
                    return;
                }

                const formData = new FormData();
                formData.append('type', 'url');
                formData.append('url', urlInput.value);
                formData.append('thumbnail', pickerInput ? pickerInput.value : '');
                const urlToken = Joomla.getOptions('csrf.token', '');
                if (urlToken) formData.append(urlToken, '1');

                fetch(this.config.ajaxEndpoint, {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                })
                    // A refusal (status 403, an expired form token) or an answer that is not JSON is said under the
                    // address, as the address's own errors are.
                    .then(Alfa.refusal.read)
                    .then(data => {
                        if (data.success) {
                            this.addPreviewToContainer(data.html);
                            urlError.classList.remove('visible');
                            modal.hide();
                            urlInput.value = '';
                        } else {
                            urlError.innerText = data.message;
                            urlError.classList.add('visible');
                        }
                    })
                    .catch(() => {
                        urlError.innerText = this.getText(this.config.messages.loadPreviewError, 'Error');
                        urlError.classList.add('visible');
                    });
            });
        },

        //  Media error handling

        mediaErrorHandler() {
            const mediaThumbnails = this.root.querySelectorAll(this.config.thumbnailImageSelector);

            mediaThumbnails.forEach(thumb => {
                const mediaCard = thumb.closest(this.config.cardSelector);

                if (!mediaCard) return;

                const errorContainer = mediaCard.querySelector(this.config.cardErrorContainerSelector);
                const src = thumb.getAttribute('src');

                if (!src || src.trim() === '') {
                    mediaCard.classList.add('has-thumbnail-error');
                } else {
                    mediaCard.classList.remove('has-thumbnail-error');

                    if (errorContainer) {
                        errorContainer.innerHTML = '';
                    }

                    thumb.style.display = '';
                }
            });
        },

        blockSaveButton() {
            const form = document.getElementById('adminForm') || document.querySelector('form');
            if (!form) return;

            form.addEventListener('submit', (e) => {
                const task = form.task.value;
                const errorCards = Array.from(this.root.querySelectorAll('.has-thumbnail-error'));
                const mediaThumbnailErrorMsg = this.getText(this.config.messages.thumbnailErrorAlert);

                const actualErrors = errorCards.filter(card => {
                    const deleteFlag = card.querySelector(this.config.deleteFlagSelector);

                    return !(deleteFlag && deleteFlag.checked);
                });

                if (actualErrors.length > 0) {
                    if (task.endsWith('.cancel')) return;

                    e.preventDefault();
                    Alfa.alert(mediaThumbnailErrorMsg);
                    actualErrors[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
        },

        //  Media upload limiter

        mediaLimiter() {
            const inputs = this.root.querySelectorAll('input[name^="jform[media]"][name$="[type]"]');

            const uniqueMediaIds = new Set();

            inputs.forEach(input => {
                const match = input.name.match(/jform\[media\]\[([^\]]+)\]\[type\]/);
                if (match) {
                    uniqueMediaIds.add(match[1]);
                }
            });

            return uniqueMediaIds.size;
        },

        // The slots left; none says the limit through say(): the page's message area for a file dropped or chosen on
        // the page, the popup's own line for an address given in the Insert from URL popup.
        checkMediaSlotAvailability(say = (message) => this.showError(message)) {
            const currentTotal= this.mediaLimiter();
            const maxAllowed= this.config.allowMultiple ? 100 : 1;
            const availableSlots= maxAllowed - currentTotal;

            if (availableSlots <= 0) {
                say(this.getText('COM_ALFA_MEDIA_LIMIT_REACHED', 'Maximum media limit reached. Cannot add more files.'));
                return 0;
            }

            return availableSlots;
        },

        //  Preview / grid helpers

        fetchMediaPreview(mediaData, identifier, type) {
            const formData = new FormData();
            formData.append('mediaData', mediaData);
            formData.append('identifier', identifier);
            formData.append('type', type);
            const token = Joomla.getOptions('csrf.token', '');
            if (token) formData.append(token, '1');

            fetch(this.config.ajaxEndpoint, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            })
                // A refusal (status 403, an expired form token) is JSON too: its message is shown below as any
                // other error's. Only an answer that is not JSON at all falls to the generic notice.
                .then(response => response.json().catch(() => {
                    throw new Error('Network response was not ok');
                }))
                .then(data => {
                    if (data.success) {
                        this.addPreviewToContainer(data.html);
                        this.updateFileInputOrder();
                    } else {
                        this.showError(data.message || this.getText(this.config.messages.loadPreviewError, 'Error'));
                    }
                })
                .catch(error => {
                    this.showError(this.getText(this.config.messages.loadPreviewError, 'Error'));
                });
        },

        addPreviewToContainer(html) {
            const container = this.root.querySelector(this.config.gridSelector);
            if (!container) return;

            const placeholder = container.querySelector(this.config.placeholderSelector);
            if (placeholder) placeholder.remove();

            container.insertAdjacentHTML('beforeend', html);

            this.mediaErrorHandler();
        },

        updateFileInputOrder() {
            const container   = this.root.querySelector(this.config.gridSelector);
            const hiddenInput = this.root.querySelector(this.config.fileInputSelector);

            if (!container || !hiddenInput) return;

            const dataTransfer = new DataTransfer();
            const cards = container.querySelectorAll(this.config.cardSelector);

            cards.forEach(card => {
                if (card.classList.contains(this.config.deletedCardClass)) return;

                const sourceInput = card.querySelector(this.config.sourceInputSelector);
                if (!sourceInput) return;

                const source = sourceInput.value;

                if (source.startsWith('blob:')) {
                    const file = this.fileMap.get(source);
                    if (file) dataTransfer.items.add(file);
                }
            });

            hiddenInput.files = dataTransfer.files;

        },

        updatePlaceholder() {
            const container = this.root.querySelector(this.config.gridSelector);
            if (!container) return;

            const visibleCards = container.querySelectorAll( `${this.config.cardSelector}:not(.${this.config.deletedCardClass})` );
            const placeholder = container.querySelector(this.config.placeholderSelector);

            if (visibleCards.length === 0 && !placeholder) {
                const empty = this.root.querySelector(this.config.emptyTemplateSelector);

                if (empty) {
                    container.appendChild(empty.content.cloneNode(true));
                }
            } else if (visibleCards.length > 0 && placeholder) {
                placeholder.remove();
            }
        },

        //  Cleanup

        destroy() {
            if (this.sortableInstance) {
                this.sortableInstance.destroy();
                this.sortableInstance = null;
            }
            this.fileMap.forEach((file, key) => {
                if (key.startsWith('blob:')) URL.revokeObjectURL(key);
            });
            this.fileMap.clear();
        },
    };

    const start = () => {
        document.querySelectorAll('[data-media-zone]').forEach((zone) => {
            zone.mediaManager = MediaManager.create(zone);
            zone.mediaManager.init();
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }

    window.MediaManager = MediaManager;
})();

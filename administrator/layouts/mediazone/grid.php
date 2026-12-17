<?php
	/**
	 * @package    Alfa Commerce
	 * @author     Agamemnon Fakas <info@easylogic.gr>
	 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
	 * @license    GNU General Public License version 3 or later; see LICENSE
	 *
	 * Media Management Layout
	 * Toolbar with dropdown actions, drop area, URL modal, and media grid
	 */

	\defined('_JEXEC') or die;

	use Alfa\Component\Alfa\Administrator\Helper\Dialogs;
	use Alfa\Component\Alfa\Administrator\Helper\MediaHelper;
	use Alfa\Component\Alfa\Administrator\Service\Media\MediaLimits;
	use Joomla\CMS\Component\ComponentHelper;
	use Joomla\CMS\Factory;
	use Joomla\CMS\Uri\Uri;
	use Joomla\CMS\Layout\LayoutHelper;
	use Joomla\CMS\Language\Text;
	use Joomla\CMS\Toolbar\Toolbar;
	use Joomla\CMS\HTML\HTMLHelper;

	extract($displayData);

	$app      = Factory::getApplication();
	$params   = ComponentHelper::getParams('com_alfa');
	$document = $app->getDocument();
	$user     = $app->getIdentity();
	$medias   = $data ?? [];

	// Get allowed MIME from config (empty = all standard image types)
	$mimes = MediaHelper::resolveAllowedMimes($params->get('media_mime'));
	$allowedTypes = explode(',', $allowedTypes[0]);

	// Pass options to JS
	$document->addScriptOptions('com_alfa.mimes', $mimes);
	$document->addScriptOptions('com_alfa.multiple', $multiple);
	$document->addScriptOptions('com_alfa.types', $allowedTypes);
	$document->addScriptOptions('com_alfa.maxUploadSize', MediaLimits::upload());

	// Set media-picker options required by joomla-field-media web component
	$document->addScriptOptions('media-picker', $supportedExtensions);
	$document->addScriptOptions('media-picker-api', [
		'apiBaseUrl' => Uri::base(true) . '/index.php?option=com_media&format=json',
	]);

	// Load required assets, com_alfa's asset registry read here too: a page of another component, or a raw AJAX
	// render, has not read it.
	$wa = $document->getWebAssetManager();
	$wa->getRegistry()->addExtensionRegistryFile('com_alfa');

	$wa->useStyle('com_alfa.mediazone')
		->useScript('com_alfa.mediazone')
		->useScript('com_alfa.sortable')
		->useScript('webcomponent.field-media')
		->useScript('webcomponent.media-select');

	// Translatable strings
	$dropdownText          = Text::_('COM_ALFA_MEDIA_ACTIONS');
	$selectFromLibraryText = Text::_('COM_ALFA_MEDIA_SELECT_FROM_LIBRARY');
	$selectUrlText         = Text::_('COM_ALFA_MEDIA_SELECT_URL');
	$urlLabelText          = Text::_('COM_ALFA_MEDIA_URL_LABEL');
	$insertUrlTitle        = Text::_('COM_ALFA_MEDIA_INSERT_URL');
	$urlThumbnailText      = Text::_('COM_ALFA_MEDIA_URL_THUMBNAIL');
	$urlThumbnailHintText  = Text::_('COM_ALFA_MEDIA_URL_THUMBNAIL_HINT');
	$closeText             = Text::_('JCLOSE');
	$addUrlText            = Text::_('COM_ALFA_MEDIA_ADD_URL');

	// Pass variables of translations to Javascript; the popup's own words, and its Delete.
	Dialogs::load();
	Text::script('JACTION_DELETE');
	Text::script('JSELECT');
	Text::script('JCLOSE');
	Text::script('JCANCEL');
	Text::script('COM_ALFA_MEDIA_THUMBNAIL_ERROR_ALERT');
    Text::script('COM_ALFA_MEDIA_LIMIT_REACHED_ERROR');
	Text::script('COM_ALFA_MEDIA_DELETE_CONFIRM');
	Text::script('COM_ALFA_MEDIA_DELETE_LINK_CONFIRM');
	Text::script('COM_ALFA_MEDIA_NO_VALID_FILES');
	Text::script('COM_ALFA_MEDIA_SOME_INVALID');
	Text::script('COM_ALFA_MEDIA_LOAD_PREVIEW_ERROR');
	Text::script('COM_ALFA_MEDIA_TYPE_NOT_ALLOWED');
	Text::script('COM_ALFA_MEDIA_MIME_NOT_SUPPORTED');
	Text::script('COM_ALFA_MEDIA_FILE_TOO_LARGE');
	Text::script('COM_ALFA_MEDIA_LIMIT_REACHED');

	// Every id inside the zone starts with the field's own id, so two zones on one page never share one.
	$zone = htmlspecialchars($fieldId, ENT_QUOTES, 'UTF-8');

	// Toolbar
	$mediaToolbar = new Toolbar($fieldId . '-media-actions-toolbar');

	$dropdown = $mediaToolbar->dropdownButton('media-actions')
		->text($dropdownText)
		->toggleSplit(false)
		->icon('icon-images')
		->buttonClass('btn btn-success');

	$childBar = $dropdown->getChildToolbar();

	if(in_array('media', $allowedTypes)){
		$childBar->appendButton(
			'Custom',
			<<<HTML
                <button type="button" class="btn media-action-select-media dropdown-item">
                    <span class="icon-folder-open"></span> {$selectFromLibraryText}
                </button>
            HTML
		);
	}

	if(in_array('url', $allowedTypes)){
		$childBar->appendButton(
			'Custom',
			<<<HTML
            <button type="button"
                class="btn media-action-select-url dropdown-item"
                data-bs-toggle="modal"
                data-bs-target="#{$zone}-url-modal">
                <span class="icon-upload"></span> {$selectUrlText}
            </button>
        HTML
		);
	}

	// URL Modal
	$urlPopup = <<<HTML
    <div class="d-flex flex-column gap-4 mb-3 px-5 py-3">
        <div>
            <label for="{$zone}-url-input" class="form-label">{$urlLabelText}</label>
            <input type="url" class="form-control" id="{$zone}-url-input" data-media-url-input placeholder="https://example.com">
            <small id="{$zone}-url-error" class="hidden" data-media-url-error>-</small>
        </div>
        <div class="media-url-thumb">
            <small class="media-url-thumb-hint">{$urlThumbnailHintText}</small>
            <button type="button" class="btn btn-outline-secondary btn-sm media-url-thumbnail-btn">{$urlThumbnailText}</button>
        </div>
        <div>
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{$closeText}</button>
            <button type="button" class="btn btn-primary" id="{$zone}-url-submit" data-media-url-submit>{$addUrlText}</button>
        </div>
    </div>
HTML;

	// Media picker shared attributes: the client's own base, so a Joomla in a subfolder keeps its path.
	$mediaPickerUrl = Uri::base(true) . '/index.php?option=com_media&view=media&tmpl=component&mediatypes=0'
		. ($app->isClient('administrator') ? '&asset=com_alfa&author=' . $user->id . '&path=local-images:/' : '');

	$pickerAttrs = [
		'style'                => 'border-radius: 15px',
		'class'                => 'field-media-wrapper',
		'types'                => 'images',
		'base-path'            => Uri::root(),
		'root-folder'          => 'images',
		'url'                  => $mediaPickerUrl,
		'input'                => '.field-media-input',
		'button-select'        => '.button-select',
		'button-clear'         => '.button-clear',
		'preview'              => 'static',
		'preview-container'    => '.field-media-preview',
		'supported-extensions' => json_encode($supportedExtensions),
	];

	$pickerAttrString = '';
	foreach ($pickerAttrs as $key => $value) {
		$pickerAttrString .= ' ' . $key . '="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';
	}

	// What an empty gallery says.
	$emptyTitle = Text::_('COM_ALFA_MEDIA_NO_ITEMS');
	$emptyText  = Text::_('COM_ALFA_MEDIA_NO_ITEMS_DESC');
	$emptyHtml  = <<<HTML
                    <div class="media-placeholder">
                        <div class="media-placeholder-icon">
                            <span class="icon-images" aria-hidden="true"></span>
                        </div>
                        <p>{$emptyTitle}</p>
                        <p class="text-muted">{$emptyText}</p>
                    </div>
HTML;
?>


<div class="media-management-section" data-media-zone
     data-multiple="<?= $multiple ? '1' : '0'; ?>"
     data-types="<?= htmlspecialchars(json_encode(array_values($allowedTypes)), ENT_QUOTES, 'UTF-8'); ?>">
    <!-- Toolbar -->
    <div class="media-toolbar-wrapper mb-3">
		<?= $mediaToolbar->render(); ?>
    </div>

    <!-- Dropzone -->
    <div class="media-dropzone">

        <!-- Overlay (shown when dragging files) -->
        <div class="media-dropzone-overlay">
            <div class="media-dropzone-icon">
                <span class="icon-cloud-upload" aria-hidden="true"></span>
                <p><?= Text::_('COM_ALFA_MEDIA_DROP_HERE'); ?></p>
            </div>
        </div>

        <!-- Drop area inner -->
        <div class="media-dropzone-inner">
            <!-- Media Grid (Sortable) -->
            <div id="<?= $zone; ?>-grid" class="media-grid" data-media-grid>
				<?php if (!empty($medias)): ?>
					<?php foreach ($medias as $media): ?>
						<?= LayoutHelper::render('mediazone.item', ['media' => $media], null, ['component' => 'com_alfa', 'client' => 1]); ?>
					<?php endforeach; ?>
				<?php else: ?>
					<?= $emptyHtml; ?>
				<?php endif; ?>
            </div>
            <?php // What the script shows again once the last card is deleted. ?>
            <template data-media-empty><?= $emptyHtml; ?></template>
        </div>
    </div>

    <!--
         Hidden UI (modals, pickers, file input)
         -->

    <!-- URL Modal -->
	<?= HTMLHelper::_('bootstrap.renderModal',
		$fieldId . '-url-modal',
		[
			'title'    => $insertUrlTitle,
			'backdrop' => 'static',
		],
		$urlPopup
	); ?>

    <!-- Media pickers (triggered via JS only) -->
    <div class="media-picker-controls" style="display: none;">

        <!-- Library picker -->
        <joomla-field-media
                id="<?= $zone; ?>-picker-library"
			<?= $pickerAttrString; ?>
                modal-title="<?= Text::_('COM_ALFA_INSERT_MEDIA_MODAL'); ?>">
            <div class="input-group">
                <input type="text"
                       id="<?= $zone; ?>-picker-input"
                       data-media-picker-input
                       class="form-control field-media-input"
                       style="display: none;"
                       aria-hidden="true">
                <button type="button"
                        class="btn btn-success button-select"
                        id="<?= $zone; ?>-picker-open"
                        data-media-picker-open>
                    <span class="icon-images" aria-hidden="true"></span>
                </button>
                <button type="button"
                        class="btn btn-danger button-clear"
                        id="<?= $zone; ?>-picker-clear"
                        style="display: none;">
                    <span class="icon-times" aria-hidden="true"></span>
                </button>
            </div>
        </joomla-field-media>

        <!-- Thumbnail picker -->
        <joomla-field-media
                id="<?= $zone; ?>-picker-thumbnail"
                data-media-thumbnail-picker
			<?= $pickerAttrString; ?>
                modal-title="<?= Text::_('COM_ALFA_SELECT_THUMBNAIL_MODAL_TITLE'); ?>">
            <div class="input-group">
                <input type="text"
                       id="<?= $zone; ?>-thumbnail-input"
                       class="form-control field-media-input media-thumbnail-picker-input"
                       style="display: none;"
                       aria-hidden="true">
                <button type="button"
                        class="btn btn-success button-select"
                        id="<?= $zone; ?>-thumbnail-open"
                        data-media-thumbnail-open>
                </button>
                <button type="button"
                        class="btn btn-danger button-clear"
                        style="display: none;">
                    <span class="icon-times" aria-hidden="true"></span>
                </button>
            </div>
        </joomla-field-media>

    </div>

    <!-- Hidden file input for drag & drop uploads -->
    <input type="file"
           name="jform[uploads][]"
           id="<?= $zone; ?>-file-input"
           data-media-file-input
           multiple
           accept="image/*"
           style="display: none;"
           aria-hidden="true">

</div><!-- /.media-management-section -->
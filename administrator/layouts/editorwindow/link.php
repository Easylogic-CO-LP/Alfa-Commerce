<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The Link panel of the Alfa Commerce editor window, for a link to a product or to a category: the words of the link
 * (required; they start as the words selected in the editor, else the name), its title (optional, the title
 * attribute) and whether it opens in a new tab (target="_blank" rel="noopener"). The window's script
 * (editor-window.js) shows it while a Link is chosen and writes the link from it into "Will put in the text:".
 * Overridable as html/layouts/com_alfa/editorwindow/link.php.
 *
 * @var array{} $displayData
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
?>
<fieldset class="border rounded p-2 mb-2" data-ew-panel="link" hidden>
    <legend class="h6 float-none w-auto px-1 mb-1" data-ew-panel-title></legend>
    <div class="row g-2">
        <div class="col-12 col-md-6">
            <label class="form-label" for="ew-link-words"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK_WORDS'); ?></label>
            <input type="text" class="form-control form-control-sm" id="ew-link-words" required data-ew-link="words" aria-describedby="ew-link-words-desc">
            <div class="form-text" id="ew-link-words-desc"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK_WORDS_DESC'); ?></div>
        </div>
        <div class="col-12 col-md-6">
            <label class="form-label" for="ew-link-title"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK_TITLE'); ?></label>
            <input type="text" class="form-control form-control-sm" id="ew-link-title" data-ew-link="title" aria-describedby="ew-link-title-desc">
            <div class="form-text" id="ew-link-title-desc"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK_TITLE_DESC'); ?></div>
        </div>
        <div class="col-12">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="ew-link-blank" data-ew-link="blank">
                <label class="form-check-label" for="ew-link-blank"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK_NEW_TAB'); ?></label>
            </div>
            <div class="form-text"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK_DESC'); ?></div>
        </div>
    </div>
</fieldset>

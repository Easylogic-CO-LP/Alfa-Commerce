<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The last line of every page of the Alfa Commerce editor window, in its bar (editorwindow.bar): "Will put in the
 * text:", always visible, with exactly what Insert puts, written again by the window's script (editor-window.js) on
 * every choice, and Insert, the bar's one primary button, which puts it where the editor's cursor is and closes the
 * window. Until something is chosen the line says so and Insert waits. Overridable as
 * html/layouts/com_alfa/editorwindow/insert.php.
 *
 * @var array{} $displayData
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

foreach (['NOTHING_YET', 'LINK_WORDS_MISSING', 'PARTS_NONE', 'TICK_ONE', 'TICK_MANUFACTURER', 'MANUFACTURER_PARTS_NONE', 'LINK_TO', 'CARD_OF', 'PUT_OF', 'REMOVE', 'ONE_CATEGORY_ONLY', 'ONE_MANUFACTURER_ONLY', 'ALL_ALONE'] as $key) {
    Text::script('COM_ALFA_EDITOR_WINDOW_' . $key);
}
?>
<div class="d-flex flex-wrap align-items-center gap-2">
    <span class="fw-semibold"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_WILL_PUT'); ?></span>
    <code class="flex-grow-1 text-break" data-ew-will aria-live="polite"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_NOTHING_YET'); ?></code>
    <button type="button" class="btn btn-primary" data-ew-insert disabled><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_INSERT'); ?></button>
</div>

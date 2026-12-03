<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The Link panel of the Alfa Commerce editor window, in its bar's settings, for a link to a product, a combination, a
 * category or a manufacturer: the words of the link (required; they start as the words selected in the editor, else
 * the name), its title (optional, the title attribute) and New tab (Joomla's switcher: Yes gives target="_blank"
 * rel="noopener"), each with its worked example behind a "?". The window's script (editor-window.js) shows it while a
 * Link is chosen and writes the link from it into "Will put in the text:". Overridable as
 * html/layouts/com_alfa/editorwindow/link.php.
 *
 * @var array{} $displayData
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;

$layouts = ['component' => 'com_alfa', 'client' => 1];
$help = static fn (string $more, string $about): string => LayoutHelper::render('editorwindow.help', ['more' => $more, 'about' => $about], null, $layouts);
?>
<fieldset class="mb-2" data-ew-panel="link" aria-labelledby="ew-panel-link-title" hidden>
    <div class="mb-1">
        <span class="ew-title" id="ew-panel-link-title" data-ew-panel-title></span><?php echo $help(Text::_('COM_ALFA_EDITOR_WINDOW_LINK_DESC'), Text::_('COM_ALFA_EDITOR_WINDOW_LINK')); ?>
    </div>
    <div class="d-flex flex-wrap align-items-start gap-3">
        <div>
            <label class="ew-label" for="ew-link-words"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK_WORDS'); ?></label><?php echo $help(Text::_('COM_ALFA_EDITOR_WINDOW_LINK_WORDS_DESC'), Text::_('COM_ALFA_EDITOR_WINDOW_LINK_WORDS')); ?>
            <input type="text" class="form-control form-control-sm" id="ew-link-words" required data-ew-link="words">
        </div>
        <div>
            <label class="ew-label" for="ew-link-title"><?php echo Text::_('COM_ALFA_EDITOR_WINDOW_LINK_TITLE'); ?></label><?php echo $help(Text::_('COM_ALFA_EDITOR_WINDOW_LINK_TITLE_DESC'), Text::_('COM_ALFA_EDITOR_WINDOW_LINK_TITLE')); ?>
            <input type="text" class="form-control form-control-sm" id="ew-link-title" data-ew-link="title" placeholder="<?php echo htmlspecialchars(Text::_('COM_ALFA_EDITOR_WINDOW_OPTIONAL'), ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="align-self-end">
            <?php echo LayoutHelper::render('editorwindow.switcher', ['id' => 'ew-link-blank', 'label' => Text::_('COM_ALFA_EDITOR_WINDOW_LINK_NEW_TAB'), 'name' => 'blank'], null, $layouts); ?>
        </div>
    </div>
</fieldset>

<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The foot of every page of the Alfa Commerce editor window, always in the same place: a bar held at the bottom of the
 * window while the list above it scrolls (editor-window.css, position: sticky, a top border in Atum's colours), with
 * the settings of what was picked (a product's or a combination's Link or Card, the categories or the manufacturers
 * ticked, a field), then the line "Will put in the text:" and Insert (editorwindow.insert). The page's panels sit in
 * the settings; the window's script (editor-window.js) shows the one that belongs to the pick, none before one, and
 * the list keeps its place and its scroll. It puts the window's script and stylesheet on the page. Overridable as
 * html/layouts/com_alfa/editorwindow/bar.php.
 *
 * @var array{settings: string} $displayData
 *      settings  The page's panels, HTML: each marked data-ew-panel and hidden until its pick.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Layout\LayoutHelper;

Factory::getApplication()->getDocument()->getWebAssetManager()
    ->useScript('core')
    ->useScript('com_alfa.editor-window')
    ->useStyle('com_alfa.editor-window');
?>
<div class="ew-bar" data-ew-bar>
    <div class="ew-settings" data-ew-settings hidden>
        <?php echo $displayData['settings']; ?>
    </div>
    <?php echo LayoutHelper::render('editorwindow.insert', [], null, ['component' => 'com_alfa', 'client' => 1]); ?>
</div>

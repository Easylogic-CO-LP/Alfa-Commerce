<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * An option's help in the Alfa Commerce editor window: its one short line, if any, and behind a small "?" the longer
 * worked example with the variable's words, opened in place by the browser's own details element (no script, no
 * dialog). It is drawn inline, right after the option's label: How many ? opens "Left empty, 8. Up to 48: for example
 * 4 gives count=4." on the line below the label (editor-window.css).
 * Screen readers hear "More about How many" for the "?". Overridable as html/layouts/com_alfa/editorwindow/help.php.
 *
 * @var array{line?: string, more: string, about: string} $displayData
 *      line   The short line, HTML; '' or absent for none.
 *      more   The worked example, HTML.
 *      about  What the help is about, plain text: the option's label.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$line = (string) ($displayData['line'] ?? '');
?>
<details class="ew-help" data-ew-help>
    <summary class="form-text mt-0"><?php echo $line !== '' ? $line . ' ' : ''; ?><span class="badge rounded-pill text-bg-secondary" aria-hidden="true">?</span><span class="visually-hidden"><?php echo Text::sprintf('COM_ALFA_EDITOR_WINDOW_HELP_MORE', htmlspecialchars((string) $displayData['about'], ENT_QUOTES, 'UTF-8')); ?></span></summary>
    <div class="form-text mt-1"><?php echo $displayData['more']; ?></div>
</details>

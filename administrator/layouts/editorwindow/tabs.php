<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * The tabs of the Alfa Commerce editor window (EditorWindow::tabs()), at the top of each of its pages: Products,
 * Categories, Manufacturers, Fields, those the user may open, each a link to its page for the same editor; the page's own tab is
 * marked as the current one. Each tab is a page of its own (its own list, search and pages), so they are links drawn as
 * Joomla's own tabs (joomla-tab, as on an article's edit screen) from Atum's variables in editor-window.css: the
 * others in the text colour, the current one in the tab colour with the bar under it, in light and dark alike.
 * Overridable as html/layouts/com_alfa/editorwindow/tabs.php.
 *
 * @var array{tabs: array<string, string>, active: string} $displayData
 *      tabs    The tab (EditorWindow::TAB_) => its address.
 *      active  The tab of this page.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$labels = [
    'products' => 'COM_ALFA_EDITOR_WINDOW_TAB_PRODUCTS',
    'categories' => 'COM_ALFA_EDITOR_WINDOW_TAB_CATEGORIES',
    'manufacturers' => 'COM_ALFA_EDITOR_WINDOW_TAB_MANUFACTURERS',
    'fields' => 'COM_ALFA_EDITOR_WINDOW_TAB_FIELDS',
];
?>
<nav class="ew-tabs mb-3" aria-label="<?php echo htmlspecialchars(Text::_('COM_ALFA_EDITOR_WINDOW_TABS'), ENT_QUOTES, 'UTF-8'); ?>">
    <?php foreach ($displayData['tabs'] as $tab => $address) : ?>
        <a class="ew-tab" href="<?php echo Route::_($address); ?>" data-ew-tab="<?php echo htmlspecialchars($tab, ENT_QUOTES, 'UTF-8'); ?>"<?php echo $tab === $displayData['active'] ? ' aria-current="page"' : ''; ?>><?php echo Text::_($labels[$tab] ?? $tab); ?></a>
    <?php endforeach; ?>
</nav>

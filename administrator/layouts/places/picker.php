<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * The parent picker of a place: Joomla's fancy select of the countries and the parent the place has, which asks the
 * server for the places of every depth as staff type two characters or more of a name or a code (task places.search,
 * an answer of value and text pairs, the field's own JavaScript). An administrator template overrides it in
 * html/layouts/com_alfa/places/picker.php.
 *
 * @var array $displayData The field's layout data (FormField::getLayoutData()) with options and url (the search's
 *                         address, with the form token and the place to leave out).
 */

extract($displayData);

$escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$attr = '';
$attr .= !empty($size) ? ' size="' . (int) $size . '"' : '';
$attr .= !empty($autofocus) ? ' autofocus' : '';
$attr .= !empty($onchange) ? ' onchange="' . $onchange . '"' : '';
$attr .= $dataAttribute ?? '';

if (!empty($readonly) || !empty($disabled)) {
    $attr .= ' disabled="disabled"';
}

$attr2 = !empty($class) ? ' class="' . $escape((string) $class) . '"' : '';
$attr2 .= ' placeholder="' . $escape((string) ($hint ?: Text::_('COM_ALFA_PLACES_PARENT_SEARCH'))) . '"';
$attr2 .= ' search-placeholder="' . $escape(Text::_('COM_ALFA_PLACES_PARENT_SEARCH')) . '"';
$attr2 .= ' remote-search url="' . $escape((string) $url) . '" term-key="term" min-term-length="2"';
// A search refused (the page outlived the session, a right taken away) says why under the picker (Alfa.refusal).
$attr2 .= ' data-alfa-search';

if (!empty($required)) {
    $attr .= ' required class="required"';
    $attr2 .= ' required';
}

$select = HTMLHelper::_('select.genericlist', $options, $name, trim($attr), 'value', 'text', $value, $id);

if (!empty($readonly)) {
    $select = HTMLHelper::_('select.genericlist', $options, '', trim($attr), 'value', 'text', $value, $id)
        . '<input type="hidden" id="' . $escape((string) $id) . '-value" name="' . $escape((string) $name) . '" value="' . $escape((string) $value) . '">';
}

Text::script('JGLOBAL_SELECT_NO_RESULTS_MATCH');
Text::script('JGLOBAL_SELECT_PRESS_TO_SELECT');
// com_alfa's asset registry, read here too: a page of another component, or a raw AJAX render, has not read it.
$assets = Factory::getApplication()->getDocument()->getWebAssetManager();
$assets->getRegistry()->addExtensionRegistryFile('com_alfa');
$assets->usePreset('choicesjs')
    ->useScript('webcomponent.field-fancy-select')
    ->useScript('com_alfa.admin.refusal');
?>
<joomla-field-fancy-select<?php echo $attr2; ?>><?php echo $select; ?></joomla-field-fancy-select>

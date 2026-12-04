<?php

/**
 * Alfa Commerce
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * An account picker (ScopeusersField, StaffusersField): Joomla's fancy select searching the accounts as typed, from
 * minTermLength letters, through url (Joomla's remote search adds the typed text as like), never listing every account
 * of the site. Its select holds the form's own options and the accounts the record holds; an account the search finds
 * joins it when picked. A read only field shows the held ones and posts them unchanged. A search refused (the page
 * outlived the session, a right taken away) says why under the field (data-alfa-search, read by
 * com_alfa.admin.refusal), where an empty list would say nothing. A template overrides this layout at
 * html/layouts/com_alfa/form/field/accounts.php.
 *
 * Receives Joomla's list field layout data (as joomla.form.field.list-fancy-select) and: url (the search's address,
 * with the form's token), minTermLength (the letters a search starts from), searchHint (the search box's words, when
 * the field has no hint of its own).
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$name = (string) $displayData['name'];
$id = (string) $displayData['id'];
$value = $displayData['value'];
$options = (array) $displayData['options'];
$multiple = (bool) $displayData['multiple'];
$readonly = (bool) $displayData['readonly'];
$required = (bool) $displayData['required'];
$class = (string) $displayData['class'];
$minTermLength = (int) $displayData['minTermLength'];
$hint = (string) $displayData['hint'] ?: (string) $displayData['searchHint'];

$attr = (!empty($displayData['size']) ? ' size="' . (int) $displayData['size'] . '"' : '')
    . ($multiple ? ' multiple' : '')
    . ($displayData['autofocus'] ? ' autofocus' : '')
    . ($displayData['onchange'] ? ' onchange="' . $displayData['onchange'] . '"' : '')
    . $displayData['dataAttribute']
    // A read only list is a disabled one, as Joomla's own: what it holds is posted by the hidden inputs below.
    . ($readonly || $displayData['disabled'] ? ' disabled="disabled"' : '')
    . ($required ? ' required class="required"' : '');
$html = [];

if ($readonly) {
    $html[] = HTMLHelper::_('select.genericlist', $options, '', trim($attr), 'value', 'text', $value, $id);
    $held = $multiple ? (array) $value : [(string) $value];

    foreach ($held === [] ? [''] : $held as $one) {
        $html[] = '<input type="hidden" name="' . $esc($name) . '" value="' . $esc((string) $one) . '">';
    }
} else {
    $html[] = HTMLHelper::_('select.genericlist', $options, $name, trim($attr), 'value', 'text', $value, $id);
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
<joomla-field-fancy-select remote-search data-alfa-search term-key="like" min-term-length="<?php echo $minTermLength; ?>" url="<?php echo $esc((string) $displayData['url']); ?>"
                           placeholder="<?php echo $esc($hint); ?>" search-placeholder="<?php echo $esc($hint); ?>"<?php echo $class !== '' ? ' class="' . $esc($class) . '"' : ''; ?><?php echo $required ? ' required' : ''; ?>><?php echo implode('', $html); ?></joomla-field-fancy-select>

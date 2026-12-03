<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * A yes or no option of the Alfa Commerce editor window as Joomla's switcher, the markup of the Options screens
 * (layouts/joomla/form/field/radio/switcher.php, with its stylesheet): two radios, No and Yes, named by the option,
 * each marked data-ew-switch with the option's name. For example "Link after them" Yes leaves the variable as it is,
 * No ends it with link=0. Overridable as html/layouts/com_alfa/editorwindow/switcher.php.
 *
 * @var array{id: string, label: string, name: string, on?: bool} $displayData
 *      id     The fieldset's id; the radios' are the id with 0 and 1, their name is the id.
 *      label  The option's name, shown before the switch.
 *      name   The option's name for the window's script: data-ew-switch="name".
 *      on     Whether Yes is chosen first.
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;

Factory::getApplication()->getDocument()->getWebAssetManager()->useStyle('switcher');

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$id = $displayData['id'];
$on = !empty($displayData['on']);
?>
<fieldset class="d-flex flex-wrap align-items-center gap-2 mb-0" id="<?php echo $esc($id); ?>">
    <legend class="form-label fw-semibold float-start w-auto mb-0 me-1 fs-6"><?php echo $esc($displayData['label']); ?></legend>
    <div class="switcher">
        <input type="radio" id="<?php echo $esc($id); ?>0" name="<?php echo $esc($id); ?>" value="0" data-ew-switch="<?php echo $esc($displayData['name']); ?>"<?php echo $on ? '' : ' checked class="active"'; ?>>
        <label for="<?php echo $esc($id); ?>0"><?php echo Text::_('JNO'); ?></label>
        <input type="radio" id="<?php echo $esc($id); ?>1" name="<?php echo $esc($id); ?>" value="1" data-ew-switch="<?php echo $esc($displayData['name']); ?>"<?php echo $on ? ' checked class="active"' : ''; ?>>
        <label for="<?php echo $esc($id); ?>1"><?php echo Text::_('JYES'); ?></label>
        <span class="toggle-outside"><span class="toggle-inside"></span></span>
    </div>
</fieldset>

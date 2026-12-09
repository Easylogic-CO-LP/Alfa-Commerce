<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

/**
 * A field's "New value" button, wherever a screen picks that field's values. It opens the field's own form in a window
 * over the screen, on its values (Joomla's dialog on the field's modal layout, as Joomla opens a record in a modal), so
 * several values are added in one save. When the window closes, the screen's script (com_alfa.field-new-value) checks
 * the field in if the window left it held, asks the refresh address for the field's values again and draws them in
 * place: the values ticked before stay ticked, the new ones are ticked.
 *
 * Nothing is drawn for a user who may not edit item fields. The screen marks the place of the field's values with
 * data-value-field="<id>" (the button inside it) and loads the script on the same permission. The refresh address
 * answers Joomla's JSON with {html} holding that place drawn again, or without it when the field has left the screen.
 *
 *   echo LayoutHelper::render('itemfield.newvalue', ['field' => $field, 'refresh' => $address], null, ['component' => 'com_alfa', 'client' => 1]);
 *
 * @var array $displayData
 *   - object $field   The field: id, display_name.
 *   - string $refresh The address that draws the field's place again, before routing; asked by POST with the token.
 */
$field = $displayData['field'];
$fieldId = (int) $field->id;
$name = (string) $field->display_name;

if ($fieldId <= 0 || !AlfaHelper::can(section: 'itemfields', action: 'edit')) {
    return;
}

$attribute = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
// Joomla's dialog draws its header as HTML: the field's name goes in as text.
$dialog = [
    'popupType' => 'iframe',
    'src' => Route::_('index.php?option=com_alfa&task=itemfield.edit&layout=modal&tmpl=component&id=' . $fieldId . '&' . Session::getFormToken() . '=1', false),
    'textHeader' => Text::sprintf('COM_ALFA_ITEMFIELD_NEW_VALUE_WINDOW', $attribute($name)),
    'className' => 'alfa-dialog-field-values',
];
?>
<button type="button" class="btn btn-sm btn-outline-secondary" data-field-new-value
        aria-label="<?php echo $attribute(Text::sprintf('COM_ALFA_ITEMFIELD_NEW_VALUE_FOR', $name)); ?>"
        data-joomla-dialog="<?php echo $attribute((string) json_encode($dialog, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?>"
        data-value-checkin="<?php echo $attribute(Route::_('index.php?option=com_alfa&task=itemfields.checkin&cid[]=' . $fieldId, false)); ?>"
        data-value-refresh="<?php echo $attribute(Route::_((string) $displayData['refresh'], false)); ?>">
    <span class="icon-plus" aria-hidden="true"></span> <?php echo Text::_('COM_ALFA_ITEMFIELD_NEW_VALUE'); ?>
</button>

<?php
/**
 * Shared action button renderer for every MODAL action surface: payments,
 * shipments, item fields. Each button opens the action page (Alfa.openAction),
 * where the action runs once and renders its layout or a result notice. A plugin
 * can override by placing 'action_button.php' in its own tmpl/.
 *
 * The Tools screen is the OTHER interaction model (an AJAX card with in-place
 * progress, no modal) and renders through actions/toolcard.php instead. One
 * renderer per interaction model, not one per surface.
 *
 * Available $displayData:
 *   - action   (PluginAction)  The action definition
 *   - context  (string)        'payment' | 'shipment' | 'itemfield'
 *   - id       (int)           Entity PK (payment / shipment / field id)
 *   - data     (array)         Extra context (e.g. itemfield scope/ids)
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @since  1.0.0
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\Dialogs;
use Joomla\CMS\Language\Text;

/** @var \Alfa\Component\Alfa\Administrator\Plugin\PluginAction $action */
$action  = $displayData['action'] ?? null;
$context = $displayData['context'] ?? 'payment';
$id      = (int) ($displayData['id'] ?? 0);
$data    = (array) ($displayData['data'] ?? []);

if (!$action || !$action->isValid()) {
	return;
}

// The action opens its own page (view=action), where it runs once and renders
// its layout or a result notice. Args travel as one JSON object.
$args = json_encode([
    'context' => $context,
    'id'      => $id,
    'action'  => $action->id,
    'data'    => $data + $action->data,
    'title'   => Text::_($action->label),
    // A state-changing action is submitted, not linked: the page it opens
    // refuses a GET so a refresh or a back button cannot re-run it.
    'mutates' => $action->mutates,
]);
$onclick = "Alfa.openAction({$args}); return false;";

// A question first, in the administrator's own popup. json_encode (in Dialogs) makes the translation a valid JS
// string literal; the ONE htmlspecialchars below makes the whole handler a valid HTML attribute.
if ($action->requires_confirmation) {
	$onclick = Dialogs::confirmThen(message: Text::_($action->confirmation_message ?? $action->label), then: "Alfa.openAction({$args});");
}

$onclick = htmlspecialchars($onclick, ENT_QUOTES, 'UTF-8');

// Tooltip
$tooltipAttr = '';
if (!empty($action->tooltip)) {
	$tooltipAttr = 'title="' . htmlspecialchars(Text::_($action->tooltip)) . '"';
}
?>

<button type="button"
        class="btn <?php echo htmlspecialchars($action->class); ?> btn-sm me-1"
        onclick="<?php echo $onclick; ?>"
	<?php echo $tooltipAttr; ?>
	<?php echo !$action->enabled ? 'disabled' : ''; ?>>
    <span class="icon-<?php echo htmlspecialchars($action->icon); ?>" aria-hidden="true"></span>
	<?php echo Text::_($action->label); ?>
</button>
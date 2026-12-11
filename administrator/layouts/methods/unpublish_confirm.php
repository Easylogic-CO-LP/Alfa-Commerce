<?php

/**
 * The confirmation of taking shipping or payment methods out of the published state (unpublished, archived or trashed)
 * when products' lists would keep no published method: one button that sends the same change again, confirmed.
 * Printed after the sentence that says how many products, in the message of the change that was not made yet
 * (HasProductMethodListsTrait::publish()).
 *
 * The model judges the confirmed change again as it judged the first.
 *
 * Available $displayData:
 *   - kind (string) The kind of method: shipment or payment (MethodKind).
 *   - ids (int[]) The methods chosen.
 *   - state (int) The state they were to be given: 0 unpublished, 2 archived, -2 trashed.
 *
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 *
 * @since  2.3.0
 */

defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\MethodKind;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$kind = MethodKind::tryFrom((string) ($displayData['kind'] ?? ''));
$ids = array_values(array_filter(array_map('intval', (array) ($displayData['ids'] ?? [])), static fn (int $id): bool => $id > 0));
$change = [0 => 'unpublish', 2 => 'archive', -2 => 'trash'][(int) ($displayData['state'] ?? 0)] ?? null;

if ($kind === null || $ids === [] || $change === null) {
    return;
}
?>
<form action="<?php echo Route::_('index.php?option=com_alfa&view=' . $kind->listName()); ?>" method="post" class="mt-2" id="<?php echo $kind->listName(); ?>-state-confirm">
    <?php foreach ($ids as $id) : ?>
        <input type="hidden" name="cid[]" value="<?php echo $id; ?>">
    <?php endforeach; ?>
    <input type="hidden" name="task" value="<?php echo $kind->listName(); ?>.<?php echo $change; ?>">
    <input type="hidden" name="confirm" value="1">
    <?php echo HTMLHelper::_('form.token'); ?>
    <button type="submit" class="btn btn-warning btn-sm"><?php echo Text::_($kind->textKey('COM_ALFA_{KIND}_STATE_CONFIRM_') . strtoupper($change)); ?></button>
</form>

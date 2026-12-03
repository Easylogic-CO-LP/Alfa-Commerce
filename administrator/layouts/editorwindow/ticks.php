<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * Ticks of the Alfa Commerce editor window in one wrapping row, Bootstrap's toggle buttons as Atum draws them: real
 * checkboxes (input.btn-check) each with its label (btn btn-sm btn-outline-secondary), so the keyboard and screen
 * readers work as on any checkbox. For example a card's Picture, Name, SKU, Price, Button and Links to the product.
 * Overridable as html/layouts/com_alfa/editorwindow/ticks.php.
 *
 * @var array{label: string, ticks: list<array{id: string, text: string, attribute: string, checked?: bool}>} $displayData
 *      label  What the ticks are, for screen readers (the group's name).
 *      ticks  Each tick: its id, its label (plain text), the data attribute its box carries, whether it is ticked.
 */

\defined('_JEXEC') or die;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
?>
<div class="d-flex flex-wrap gap-1" role="group" aria-label="<?php echo $esc($displayData['label']); ?>">
    <?php foreach ($displayData['ticks'] as $tick) : ?>
        <input class="btn-check" type="checkbox" id="<?php echo $esc($tick['id']); ?>" autocomplete="off" <?php echo $tick['attribute']; ?><?php echo !empty($tick['checked']) ? ' checked' : ''; ?>>
        <label class="btn btn-sm btn-outline-secondary" for="<?php echo $esc($tick['id']); ?>"><?php echo $esc($tick['text']); ?></label>
    <?php endforeach; ?>
</div>

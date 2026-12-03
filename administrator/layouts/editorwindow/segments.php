<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

/**
 * A choice of one in the Alfa Commerce editor window as a compact segmented row, Joomla's own radio "buttons" markup
 * (layouts/joomla/form/field/radio/buttons.php): real radios (input.btn-check) each with its label (btn
 * btn-outline-secondary) in a small btn-group, so the keyboard and screen readers work as on any radio. For example
 * Show: Card | Subcategories | Products | Path | Link. The label names the group (aria-labelledby), its "?" right after
 * it. Overridable as html/layouts/com_alfa/editorwindow/segments.php.
 *
 * @var array{id: string, label: string, options: array<string, string>, attribute: string, checked?: string, hidden?: bool, help?: string} $displayData
 *      id         The fieldset's id; each radio's is the id and its value, and their name is the id.
 *      label      The choice's name, shown before the row.
 *      options    The value => its label (plain text).
 *      attribute  The data attribute each radio carries, data-ew-show for example.
 *      checked    The value chosen first; '' or absent for none.
 *      hidden     Whether the label is read by screen readers only (a row whose meaning its place gives).
 *      help       The option's help (editorwindow.help), HTML, drawn right after the label; '' or absent for none.
 */

\defined('_JEXEC') or die;

$esc = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
$id = $displayData['id'];
$checked = (string) ($displayData['checked'] ?? '');
?>
<fieldset class="ew-option mb-0" id="<?php echo $esc($id); ?>" aria-labelledby="<?php echo $esc($id); ?>-caption">
    <span class="<?php echo empty($displayData['hidden']) ? 'ew-label' : 'visually-hidden'; ?>" id="<?php echo $esc($id); ?>-caption"><?php echo $esc($displayData['label']); ?></span><?php echo (string) ($displayData['help'] ?? ''); ?>
    <div class="btn-group btn-group-sm flex-wrap radio">
        <?php foreach ($displayData['options'] as $value => $text) : ?>
            <input class="btn-check" type="radio" id="<?php echo $esc($id . '-' . $value); ?>" name="<?php echo $esc($id); ?>" value="<?php echo $esc((string) $value); ?>"
                   <?php echo $displayData['attribute']; ?><?php echo (string) $value === $checked ? ' checked' : ''; ?>>
            <label for="<?php echo $esc($id . '-' . $value); ?>" class="btn btn-outline-secondary"><?php echo $esc($text); ?></label>
        <?php endforeach; ?>
    </div>
</fieldset>
